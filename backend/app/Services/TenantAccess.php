<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Iam\LaboratoryTerm;
use App\Domain\Iam\OrganizationPermissionGate;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use LiSystem\Domain\Iam\LaravelTenantTransaction;

final class TenantAccess
{
    public function run(User $actor, string $organization, string $permission, Closure $operation): mixed
    {
        abort_unless(preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/Di', $organization), 404);

        return (new LaravelTenantTransaction(DB::connection()))->run($organization, function ($db) use ($actor, $organization, $permission, $operation): mixed {
            IdentityLock::check($actor);
            $lock = $db->table('organizations')->where('id', $organization);
            $permission === 'organization.read' ? $lock->sharedLock()->first() : $lock->lockForUpdate()->first();
            // The client chooses a candidate organization, never an authorization grant.
            // Authorization is evaluated before the callback can read or mutate its data.
            abort_unless((new OrganizationPermissionGate($db))->allows($actor->id, $organization, $permission, 'laboratory'), 403);

            $term = LaboratoryTerm::requireAccess($db, $actor);

            return $operation($db, $term);
        });
    }
}
