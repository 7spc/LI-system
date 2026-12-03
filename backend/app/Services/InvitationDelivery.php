<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use JsonException;
use LiSystem\Domain\Iam\LaravelTenantTransaction;
use Throwable;

final class InvitationDelivery
{
    private const REPORT_CURSOR_PURPOSE = 'invitation-held-report-v1';

    public function deliverOne(string $organization): ?string
    {
        $tenant = new LaravelTenantTransaction(DB::connection());
        $claim = $tenant->run($organization, function ($db) use ($organization): ?array {
            $row = $db->table('notification_outbox')->where('organization_id', $organization)
                ->whereNull('sent_at')->whereNull('discarded_at')->whereNull('delivery_started_at')
                ->where('available_at', '<=', now())->where('attempts', '<', 5)
                ->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
            if ($row === null) {
                return null;
            }

            $data = $this->payload($row->encrypted_payload, $organization);
            $current = $data !== null && $db->table('organization_invitations as i')
                ->join('users as issuer', 'issuer.id', '=', 'i.invited_by_user_id')
                ->where('i.organization_id', $organization)->where('i.token_hash', hash('sha256', $data['token']))
                ->where('i.recipient_hash', hash('sha256', strtolower($data['email'])))
                ->whereNull('i.consumed_at')->whereNull('i.revoked_at')->where('i.expires_at', '>', now())
                ->where('issuer.status', 'active')->whereColumn('issuer.security_version', 'i.inviter_security_version')
                ->exists();
            $outbox = $db->table('notification_outbox')->where('id', $row->id);
            if ($data === null || !$current) {
                $outbox->update(['discarded_at' => now(), 'encrypted_payload' => Crypt::encryptString('{}'), 'updated_at' => now()]);

                return [];
            }

            $attempt = (int) $row->attempts + 1;
            $reference = $row->delivery_reference ?? bin2hex(random_bytes(16));
            $outbox->update(['delivery_started_at' => now(), 'delivery_reference' => $reference,
                'attempts' => $attempt, 'updated_at' => now()]);

            return ['id' => $row->id, 'attempt' => $attempt, 'email' => $data['email'],
                'token' => $data['token'], 'reference' => $reference];
        });
        if ($claim === null) {
            return null;
        }
        if ($claim === []) {
            return 'discarded';
        }

        // The claim committed before SMTP. A crash, ambiguous response or failed
        // acknowledgement leaves the row out of automatic retries.
        $mayHaveSent = false;
        try {
            $url = rtrim((string) config('foundation.frontend_url'), '/').'/invitation#'.http_build_query([
                'organization_id' => $organization, 'token' => $claim['token'],
            ]);
            $sent = Mail::raw(
                "You have been invited to LI-System. Use this link before the invitation expires.\n".$url,
                function (Message $message) use ($claim, &$mayHaveSent): void {
                    $message->to($claim['email'])->subject('LI-System invitation');
                    $headers = $message->getSymfonyMessage()->getHeaders();
                    $headers->addTextHeader('X-LI-Delivery-Reference', $claim['reference']);
                    if (config('mail.invitation_postmark_metadata') === true && app()->environment(['staging', 'testing'])) {
                        $headers->addTextHeader('X-PM-Metadata-li-delivery-ref', $claim['reference']);
                        $headers->addTextHeader('X-PM-TrackLinks', 'None');
                        $headers->addTextHeader('X-PM-TrackOpens', 'false');
                    }
                    // Laravel invokes this callback while preparing the message,
                    // before firing its sending event and calling the transport.
                    $mayHaveSent = true;
                },
            );
        } catch (Throwable) {
            if ($mayHaveSent) {
                return 'uncertain';
            }

            return $this->finish($tenant, $organization, $claim['id'], $claim['attempt'], false);
        }

        if ($sent === null) {
            return 'uncertain';
        }

        return $this->finish($tenant, $organization, $claim['id'], $claim['attempt'], true);
    }

    public function hasUnresolvedDelivery(string $organization): bool
    {
        return (new LaravelTenantTransaction(DB::connection()))->run($organization,
            fn (Connection $db): bool => $this->unresolved($db, $organization)->exists());
    }

    /** @return array{rows:list<array{reference:string,started_at:string,attempts:int}>,has_more:bool,next_cursor:?string} */
    public function unresolvedReport(string $organization, int $limit, ?string $cursor = null): array
    {
        $limit = max(1, min(100, $limit));
        $after = $cursor === null ? null : $this->decodeReportCursor($cursor, $organization);

        return (new LaravelTenantTransaction(DB::connection()))->run($organization, function (Connection $db) use ($organization, $limit, $after): array {
            $query = $this->unresolved($db, $organization);
            if ($after !== null) {
                $query->whereRaw('(delivery_started_at, id) > (?, ?)', [$after['started_at'], $after['id']]);
            }
            $records = $query->orderBy('delivery_started_at')->orderBy('id')
                ->limit($limit + 1)->get(['id', 'delivery_reference', 'delivery_started_at', 'attempts']);

            $page = $records->take($limit);
            $rows = [];
            foreach ($page as $record) {
                $rows[] = ['reference' => $record->delivery_reference ?? 'legacy:'.$record->id,
                    'started_at' => (string) $record->delivery_started_at, 'attempts' => (int) $record->attempts];
            }

            $last = $page->last();
            $hasMore = $records->count() > $limit;
            $next = $hasMore && $last !== null ? Crypt::encryptString(json_encode([
                'purpose' => self::REPORT_CURSOR_PURPOSE,
                'organization' => $organization,
                'started_at' => (string) $last->delivery_started_at,
                'id' => (string) $last->id,
            ], JSON_THROW_ON_ERROR)) : null;

            return ['rows' => $rows, 'has_more' => $hasMore, 'next_cursor' => $next];
        });
    }

    /** @return array{started_at:string,id:string} */
    private function decodeReportCursor(string $cursor, string $organization): array
    {
        if ($cursor === '' || strlen($cursor) > 2048) {
            throw new InvalidArgumentException('Invalid invitation report cursor.');
        }

        try {
            $decoded = json_decode(Crypt::decryptString($cursor), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw new InvalidArgumentException('Invalid invitation report cursor.');
        }

        if (!is_array($decoded) || ($decoded['purpose'] ?? null) !== self::REPORT_CURSOR_PURPOSE
            || ($decoded['organization'] ?? null) !== $organization
            || !is_string($decoded['started_at'] ?? null)
            || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?[+-]\d{2}(?::\d{2}){0,2}\z/', $decoded['started_at'])
            || !is_string($decoded['id'] ?? null) || !preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $decoded['id'])) {
            throw new InvalidArgumentException('Invalid invitation report cursor.');
        }

        return ['started_at' => $decoded['started_at'], 'id' => $decoded['id']];
    }

    public static function closureEnabled(): bool
    {
        return config('mail.invitation_hold_closure') === true && app()->environment(['staging', 'testing']);
    }

    /** Close only a stale hold linked to an expired, revoked or consumed invitation. */
    public function closeTerminalHold(string $organization, string $reference): bool
    {
        if (!self::closureEnabled() || !preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $organization)) {
            return false;
        }

        $legacy = preg_match('/^legacy:[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $reference) === 1;
        if (!$legacy && !preg_match('/^[a-f0-9]{32}$/D', $reference)) {
            return false;
        }

        $tenant = new LaravelTenantTransaction(DB::connection());

        return $tenant->run($organization, function (Connection $db) use ($organization, $reference, $legacy): bool {
            // Match the organization-first order used by acceptance and renewal.
            if ($db->table('organizations')->where('id', $organization)->lockForUpdate()->first(['id']) === null) {
                return false;
            }
            $holds = $this->openHolds($db, $organization);
            if ($legacy) {
                $holds->where('id', substr($reference, 7))->whereNull('delivery_reference');
            } else {
                $holds->where('delivery_reference', $reference);
            }
            $rows = $holds->orderBy('id')->limit(2)->lockForUpdate()->get(['id', 'encrypted_payload']);
            if ($rows->count() !== 1) {
                return false;
            }

            $row = $rows[0];
            if (!$this->unresolved($db, $organization)->where('id', $row->id)->exists()) {
                return false;
            }
            $data = $this->payload($row->encrypted_payload, $organization);
            if ($data === null) {
                return false;
            }
            $closedAt = now();
            $terminal = $db->table('organization_invitations')->where('organization_id', $organization)
                ->where('token_hash', hash('sha256', $data['token']))
                ->where('recipient_hash', hash('sha256', strtolower($data['email'])))
                ->where(function (Builder $query) use ($closedAt): void {
                    $query->whereNotNull('revoked_at')->orWhereNotNull('consumed_at')->orWhere('expires_at', '<=', $closedAt);
                })->exists();
            if (!$terminal) {
                return false;
            }

            $db->table('notification_outbox')->where('organization_id', $organization)->where('id', $row->id)
                ->update(['discarded_at' => $closedAt, 'encrypted_payload' => Crypt::encryptString('{}'), 'updated_at' => $closedAt]);
            // Same transaction as redaction. No user session or provider outcome is asserted.
            Audit::record('invitation.delivery_hold_closed_terminal', null, $organization, $row->id);

            return true;
        });
    }

    private function unresolved(Connection $db, string $organization): Builder
    {
        return $this->openHolds($db, $organization)->where('delivery_started_at', '<=', now()->subMinute());
    }

    private function openHolds(Connection $db, string $organization): Builder
    {
        return $db->table('notification_outbox')->where('organization_id', $organization)
            ->whereNotNull('delivery_started_at')->whereNull('sent_at')->whereNull('discarded_at');
    }

    private function finish(LaravelTenantTransaction $tenant, string $organization, string $id, int $attempt, bool $sent): string
    {
        try {
            return $tenant->run($organization, function ($db) use ($id, $attempt, $sent): string {
                $row = $db->table('notification_outbox')->where('id', $id)->where('attempts', $attempt)
                    ->whereNull('sent_at')->whereNull('discarded_at')->whereNotNull('delivery_started_at');
                $change = ['delivery_started_at' => null, 'updated_at' => now()];
                if ($sent) {
                    $change += ['sent_at' => now(), 'encrypted_payload' => Crypt::encryptString('{}')];
                } else {
                    $change += ['available_at' => now()->addMinutes(5)];
                }
                if ($row->update($change) !== 1) {
                    return 'uncertain';
                }

                return $sent ? 'sent' : ($attempt >= 5 ? 'exhausted' : 'retry');
            });
        } catch (Throwable) {
            // Never clear or retry a claim when the acknowledgement could not commit.
            return 'uncertain';
        }
    }

    /** @return array{email:string,token:string}|null */
    private function payload(string $ciphertext, string $organization): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($ciphertext), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }
        if (!is_array($data) || ($data['organization'] ?? null) !== $organization
            || !is_string($data['email'] ?? null) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)
            || !is_string($data['token'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $data['token'])) {
            return null;
        }

        return ['email' => $data['email'], 'token' => $data['token']];
    }
}
