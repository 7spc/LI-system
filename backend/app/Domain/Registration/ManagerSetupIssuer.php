<?php

declare(strict_types=1);

namespace App\Domain\Registration;

use Illuminate\Database\Connection;

final class ManagerSetupIssuer
{
    /**
     * The isolated issuer supplies the DB capability. No scope is granted to
     * web processes. The returned secret must stay in the caller, never in logs.
     */
    public function prepare(Connection $issuer, string $application, int $approvalRevision): ?string
    {
        if (! app()->environment('local', 'testing') || config('mail.default') !== 'array'
            || $issuer->getDriverName() !== 'pgsql' || $issuer->getConfig('host') !== '127.0.0.1'
            || $approvalRevision < 1 || preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $application) !== 1) {
            return null;
        }

        $proof = bin2hex(random_bytes(32));
        $result = $issuer->selectOne('SELECT lab_registration.prepare_manager_setup_ticket(?, ?, ?) AS issued',
            [$application, $approvalRevision, hash('sha256', $proof)], false);

        return $result?->issued === true ? $proof : null;
    }
}
