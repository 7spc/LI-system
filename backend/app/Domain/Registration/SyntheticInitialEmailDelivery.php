<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\Connection;
use Illuminate\Mail\Transport\ArrayTransport;
use JsonException;
use LogicException;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Local rehearsal only. No runtime route, queue command, DNS, or SMTP.
 */
final readonly class SyntheticInitialEmailDelivery
{
    public function __construct(private Encrypter $encrypter) {}

    public function deliver(Connection $primary, string $case, ArrayTransport $transport): string
    {
        if ($transport::class !== ArrayTransport::class || $primary->transactionLevel() !== 0) {
            throw new LogicException('Synthetic delivery requires isolated array transport after commit.');
        }
        if (preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $case) !== 1) {
            return 'skipped';
        }

        // One atomic claim of the exact current envelope; never resend an
        // already claimed proof, even if the result cannot be recorded.
        $claim = $primary->selectOne(<<<'SQL'
            UPDATE lab_registration.initial_email_challenges
            SET delivery_started_at = clock_timestamp()
            WHERE application_id = ? AND confirmed_at IS NULL
                AND sealed_delivery IS NOT NULL AND delivery_started_at IS NULL
                AND expires_at > clock_timestamp()
            RETURNING challenge_id, digest, sealed_delivery
            SQL, [$case], false);
        if ($claim === null) {
            return 'skipped';
        }

        try {
            $payload = json_decode($this->encrypter->decrypt($claim->sealed_delivery, false), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return 'held';
        }
        if (! is_array($payload) || ($payload[0] ?? null) !== 'initial-email-delivery:v1'
            || ($payload[1] ?? null) !== $case || ($payload[2] ?? null) !== $claim->challenge_id
            || ! is_string($payload[3] ?? null) || strlen($payload[3]) > 254
            || ! str_ends_with(strtolower($payload[3]), '@example.test')
            || filter_var($payload[3], FILTER_VALIDATE_EMAIL) === false
            || ! is_string($payload[4] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $payload[4]) !== 1
            || ! is_string($claim->digest) || ! hash_equals($claim->digest, hash('sha256', $payload[4]))) {
            return 'held';
        }

        try {
            // Fragment credentials stay out of HTTP request URLs; a future
            // page must explicitly submit the proof via POST.
            $link = 'https://registration.example.test/registration/email-confirmation#'.http_build_query([
                'case' => $case, 'challenge' => $claim->challenge_id, 'proof' => $payload[4],
            ], '', '&', PHP_QUERY_RFC3986);
            $message = (new Email)->from('no-reply@example.test')->to($payload[3])
                ->subject('LI-System synthetic registration')
                ->text("Open this synthetic link to confirm your laboratory application:\n".$link);
            $message->getHeaders()->addTextHeader('X-LI-Delivery-Reference', $claim->challenge_id);
            if ($transport->send($message) === null) {
                return 'held';
            }

            $recorded = $primary->update(<<<'SQL'
                UPDATE lab_registration.initial_email_challenges
                SET delivery_recorded_at = clock_timestamp(), sealed_delivery = NULL
                WHERE application_id = ? AND challenge_id = ?
                    AND delivery_started_at IS NOT NULL AND delivery_recorded_at IS NULL
                SQL, [$case, $claim->challenge_id]);

            return $recorded === 1 ? 'captured' : 'held';
        } catch (Throwable) {
            return 'held';
        }
    }
}
