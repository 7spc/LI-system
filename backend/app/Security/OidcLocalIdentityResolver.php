<?php

declare(strict_types=1);

namespace App\Security;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Inactive Keycloak -> local-user resolution boundary.
 *
 * A caller supplies only the token and server-controlled trust policy, never
 * a decoded subject, caller-owned JWKS, email, tenant, or role. This prototype
 * is NOT exposed as middleware or an API endpoint; production activation needs
 * audited JOSE verification, approved link lifecycle, and egress controls.
 */
final class OidcLocalIdentityResolver
{
    public function __construct(
        private readonly TrustedOidcJwks $jwks,
        private readonly OidcAccessTokenVerifier $verifier,
        private readonly KeycloakNativeTokenProfile $profile,
    ) {
    }

    public function resolve(string $token, KeycloakTrustPolicy $policy, int $now): User
    {
        return $this->resolveBinding($token, $policy, $now)->user;
    }

    /**
     * Return a verified, pre-linked identity with its exact issuer, subject,
     * and link ID. This is not a reusable authorization grant.
     */
    public function resolveBinding(string $token, KeycloakTrustPolicy $policy, int $now): VerifiedNativeIdentity
    {
        if ($policy->nativeClientIds === []) {
            throw new DomainException('Keycloak native clients are not configured');
        }

        $claims = $this->verifier->verify(
            $token,
            $this->jwks->fetch($policy->jwksUrl),
            $policy->issuer,
            $policy->audience,
            $now,
        );

        $this->profile->assertAllowed($claims, $policy);

        $subject = $claims['sub'];
        if (!is_string($subject) || strlen($subject) > 255) {
            throw new DomainException('Unlinked or inactive OIDC identity');
        }

        return DB::transaction(static function () use ($policy, $subject): VerifiedNativeIdentity {
            $link = DB::table('oidc_subject_links')
                ->where('issuer', $policy->issuer)
                ->where('subject', $subject)
                ->whereNull('revoked_at')
                ->first();

            if ($link === null) {
                throw new DomainException('Unlinked or inactive OIDC identity');
            }

            $user = User::query()->whereKey($link->user_id)->sharedLock()->first();
            if ($user === null || $user->status !== 'active'
                || (int) $user->security_version !== (int) $link->security_version) {
                throw new DomainException('Unlinked or inactive OIDC identity');
            }

            // Native tokens must never be usable as platform Super Admin access.
            // Tenant membership/permission checks happen separately under RLS.
            if (DB::table('platform_role_assignments')
                ->where('user_id', $user->id)
                ->where('role_key', 'super_admin')
                ->whereNull('revoked_at')
                ->exists()) {
                throw new DomainException('Unlinked or inactive OIDC identity');
            }

            return new VerifiedNativeIdentity($user, $policy->issuer, $subject, (string) $link->id);
        });
    }
}
