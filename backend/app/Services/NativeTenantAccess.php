<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\KeycloakTrustPolicy;
use App\Security\OidcLocalIdentityResolver;
use App\Security\VerifiedNativeIdentity;
use Closure;
use Illuminate\Database\Connection;

/**
 * Inactive native token -> local identity -> tenant authorization boundary.
 *
 * Only this service accepts the raw JWT; callers never provide a local user ID,
 * subject link, role or permission grant. No API route calls this yet.
 *
 * The existing TenantAccess transaction locks the local user before checking
 * organization membership. The owner-only link revocation service takes an
 * exclusive lock on that same user and increments security_version. A revoke
 * committed first fails identity revalidation; an authorized operation already
 * holding the shared lock finishes before revocation commits.
 */
final class NativeTenantAccess
{
    public function __construct(
        private readonly OidcLocalIdentityResolver $resolver,
        private readonly TenantAccess $access,
    ) {
    }

    public function run(
        string $token,
        KeycloakTrustPolicy $policy,
        int $now,
        string $organization,
        string $permission,
        Closure $operation,
    ): mixed {
        // Token verification and JWKS retrieval occur before opening the
        // tenant transaction; never hold database locks during network I/O.
        $verified = $this->resolver->resolveBinding($token, $policy, $now);

        return $this->access->run(
            $verified->user,
            $organization,
            $permission,
            function (Connection $db) use ($verified, $operation): mixed {
                $this->assertCurrentLink($db, $verified);

                // No data access is passed to the application callback before
                // both the live tenant permission and live OIDC link pass.
                return $operation($db);
            },
        );
    }

    private function assertCurrentLink(Connection $db, VerifiedNativeIdentity $verified): void
    {
        // The existing TenantAccess::run has already checked actor status and
        // security_version while holding a shared user lock in this transaction.
        $link = $db->table('oidc_subject_links')
            ->where('id', $verified->linkId)
            ->where('issuer', $verified->issuer)
            ->where('subject', $verified->subject)
            ->where('user_id', $verified->user->id)
            ->where('security_version', (int) $verified->user->security_version)
            ->whereNull('revoked_at')
            ->first(['id']);

        abort_unless($link !== null, 401, 'Authentication required.');

        // A newly assigned platform role cannot make a native token eligible
        // for Super Admin operations, including if assigned after resolution.
        abort_unless(! $db->table('platform_role_assignments')
            ->where('user_id', $verified->user->id)
            ->where('role_key', 'super_admin')
            ->whereNull('revoked_at')
            ->exists(), 401, 'Authentication required.');
    }
}
