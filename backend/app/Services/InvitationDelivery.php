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
use JsonException;
use LiSystem\Domain\Iam\LaravelTenantTransaction;
use Throwable;

final class InvitationDelivery
{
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

    /** @return array{rows:list<array{reference:string,started_at:string,attempts:int}>,has_more:bool} */
    public function unresolvedReport(string $organization, int $limit): array
    {
        $limit = max(1, min(100, $limit));

        return (new LaravelTenantTransaction(DB::connection()))->run($organization, function (Connection $db) use ($organization, $limit): array {
            $records = $this->unresolved($db, $organization)->orderBy('delivery_started_at')->orderBy('id')
                ->limit($limit + 1)->get(['delivery_reference', 'delivery_started_at', 'attempts']);

            $rows = [];
            foreach ($records->take($limit) as $record) {
                $rows[] = ['reference' => $record->delivery_reference ?? 'not-recorded',
                    'started_at' => (string) $record->delivery_started_at, 'attempts' => (int) $record->attempts];
            }

            return ['rows' => $rows, 'has_more' => $records->count() > $limit];
        });
    }

    private function unresolved(Connection $db, string $organization): Builder
    {
        return $db->table('notification_outbox')->where('organization_id', $organization)
            ->whereNotNull('delivery_started_at')->whereNull('sent_at')->whereNull('discarded_at')
            ->where('delivery_started_at', '<=', now()->subMinute());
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
