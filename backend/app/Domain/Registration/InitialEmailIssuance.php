<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use LogicException;

final readonly class InitialEmailIssuance
{
    private const CONTACTS = 'lab_registration.initial_email_recipients';

    private const CHALLENGES = 'lab_registration.initial_email_challenges';

    public function __construct(private Encrypter $encrypter) {}

    /**
     * Internal synthetic intake only. No route, mail transport, or runtime grants.
     * A second call never rewrites the original recipient or locality.
     */
    public function reserveSyntheticRecipient(
        Connection $primary, string $case, string $email, string $governorate, string $district, string $subdistrict,
        ?string $laboratoryName = null
    ): bool {
        foreach ([$case, $governorate, $district, $subdistrict] as $ref) {
            if (! self::validReference($ref)) {
                return false;
            }
        }
        if (! self::syntheticAddress($email) || ($laboratoryName !== null && ! LaboratoryIntake::validName($laboratoryName))) {
            return false;
        }

        return $primary->transaction(function () use ($primary, $case, $email, $governorate, $district, $subdistrict, $laboratoryName): bool {
            if (! $this->lockPendingCase($primary, $case)
                || $primary->table(self::CONTACTS)->where('application_id', $case)->exists()
                || $primary->table(self::CHALLENGES)->where('application_id', $case)->exists()) {
                return false;
            }
            $primary->table(self::CONTACTS)->insert([
                'application_id' => $case,
                'governorate_id' => $governorate,
                'district_id' => $district,
                'subdistrict_id' => $subdistrict,
                'encrypted_recipient' => $this->encrypter->encrypt(json_encode($laboratoryName === null
                    ? ['initial-intake-recipient:v1', $case, $email]
                    : ['initial-intake-recipient:v1', $case, $email, $laboratoryName], JSON_THROW_ON_ERROR), false),
            ]);

            return true;
        });
    }

    /**
     * Returns only an opaque reference. The intended address and raw proof
     * are sealed together for a future isolated delivery workload.
     */
    public function issue(Connection $primary, string $case): ?string
    {
        if (! self::validReference($case)) {
            return null;
        }

        return $primary->transaction(function () use ($primary, $case): ?string {
            if (! $this->lockPendingCase($primary, $case)) {
                return null;
            }
            $recipient = $primary->table(self::CONTACTS)->useWritePdo()
                ->select('governorate_id', 'district_id', 'subdistrict_id', 'encrypted_recipient')
                ->where('application_id', $case)->first();
            if ($recipient === null) {
                return null;
            }

            $data = json_decode($this->encrypter->decrypt($recipient->encrypted_recipient, false), true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($data) || ($data[0] ?? null) !== 'initial-intake-recipient:v1'
                || ($data[1] ?? null) !== $case || ! is_string($data[2] ?? null) || ! self::syntheticAddress($data[2])) {
                return null;
            }

            $challenge = (string) Str::ulid();
            $token = bin2hex(random_bytes(32));
            $sealed = $this->encrypter->encrypt(json_encode([
                'initial-email-delivery:v1', $case, $challenge, $data[2], $token,
            ], JSON_THROW_ON_ERROR), false);

            // The case lock is shared with confirmation. One statement couples
            // the current digest and the queued delivery, including replacement.
            $row = $primary->selectOne(<<<'SQL'
                WITH stamp AS MATERIALIZED (SELECT clock_timestamp() AS issued)
                INSERT INTO lab_registration.initial_email_challenges AS current
                    (application_id, challenge_id, digest, governorate_id, district_id, subdistrict_id,
                     issued_at, expires_at, issuance_count, sealed_delivery)
                SELECT ?, ?, ?, ?, ?, ?, issued, issued + interval '20 minutes', 1, ? FROM stamp
                ON CONFLICT (application_id) DO UPDATE SET
                    challenge_id = EXCLUDED.challenge_id, digest = EXCLUDED.digest,
                    issued_at = EXCLUDED.issued_at, expires_at = EXCLUDED.expires_at,
                    issuance_count = current.issuance_count + 1, sealed_delivery = EXCLUDED.sealed_delivery,
                    delivery_started_at = NULL, delivery_recorded_at = NULL
                WHERE current.confirmed_at IS NULL AND current.issuance_count BETWEEN 1 AND 2
                    AND current.expires_at <= EXCLUDED.issued_at
                RETURNING challenge_id
                SQL, [$case, $challenge, hash('sha256', $token), $recipient->governorate_id,
                $recipient->district_id, $recipient->subdistrict_id, $sealed], false);

            return $row === null ? null : $challenge;
        });
    }

    private function lockPendingCase(Connection $primary, string $case): bool
    {
        $isolation = $primary->selectOne("SELECT current_setting('transaction_isolation') AS isolation", [], false);
        if ($isolation?->isolation !== 'read committed') {
            throw new LogicException('Registration issuance requires read committed isolation.');
        }

        return $primary->table('lab_registration.approval_cases')->select('application_id')
            ->where('application_id', $case)->lockForUpdate()->first() !== null
            && ! $primary->table('lab_registration.review_evidence')->useWritePdo()
                ->where('application_id', $case)->exists();
    }

    private static function validReference(string $ref): bool
    {
        return preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $ref) === 1;
    }

    private static function syntheticAddress(string $email): bool
    {
        return strlen($email) <= 254 && str_ends_with(strtolower($email), '@example.test')
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
