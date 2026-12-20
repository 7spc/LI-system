<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use LogicException;

final readonly class SyntheticLaboratoryIntake
{
    public function __construct(private InitialEmailIssuance $issuance) {}

    /**
     * Called by the isolated test workload, never by the confirmation HTTP process.
     *
     * @return array{case: string, challenge: string}
     */
    public function submit(Connection $primary, string $email, string $governorate, string $district, string $subdistrict, ?string $laboratoryName = null): array
    {
        if (! app()->environment('local', 'testing') || config('mail.default') !== 'array'
            || $primary->getDriverName() !== 'pgsql' || $primary->getConfig('host') !== '127.0.0.1') {
            throw new LogicException('Synthetic laboratory intake requires isolated PostgreSQL and array mail.');
        }

        return $primary->transaction(function () use ($primary, $email, $governorate, $district, $subdistrict, $laboratoryName): array {
            $case = Str::upper((string) Str::ulid());
            $primary->table('lab_registration.approval_cases')->insert([
                'application_id' => $case,
                'target_organization_id' => Str::upper((string) Str::ulid()),
            ]);
            if (! $this->issuance->reserveSyntheticRecipient($primary, $case, $email, $governorate, $district, $subdistrict, $laboratoryName)) {
                throw new LogicException('Invalid synthetic laboratory intake.');
            }
            $challenge = $this->issuance->issue($primary, $case);
            if ($challenge === null) {
                throw new LogicException('Synthetic confirmation proof was not issued.');
            }

            return ['case' => $case, 'challenge' => $challenge];
        });
    }
}
