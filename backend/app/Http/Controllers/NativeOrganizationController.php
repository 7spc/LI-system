<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Security\BearerAuthorizationHeader;
use App\Security\KeycloakTrustPolicy;
use App\Security\TrustedOidcJwks;
use App\Services\NativeTenantAccess;
use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Non-clinical native API pilot, disabled by default. Never authenticates
 * cookies and never exposes Super Admin operations or patient information.
 */
final class NativeOrganizationController
{
    public function show(
        Request $request,
        string $organization,
        BearerAuthorizationHeader $headers,
        NativeTenantAccess $access,
    ): JsonResponse {
        abort_unless(config('foundation.native_api_enabled') === true, 404);

        // Do not activate merely by flipping the enable flag. An exact
        // staging-reviewed MFA policy is mandatory for native API requests.
        $acr = config('foundation.native_required_mfa_acr');
        abort_unless(is_string($acr) && $acr !== '', 503, 'Native identity configuration is not ready.');

        $clients = config('foundation.native_keycloak_clients');
        try {
            $policy = new KeycloakTrustPolicy(
                (string) config('foundation.native_keycloak_issuer'),
                (string) config('foundation.native_keycloak_audience'),
                (string) config('foundation.native_keycloak_jwks_url'),
                is_string($clients) && $clients !== '' ? explode(',', $clients) : [],
                $acr,
            );
        } catch (DomainException) {
            abort(503, 'Native identity configuration is not ready.');
        }
        abort_unless($policy->nativeClientIds !== [], 503, 'Native identity configuration is not ready.');
        $pinned = config('foundation.native_jwks_pinned_ip');
        abort_unless(is_string($pinned) && TrustedOidcJwks::isPublicIpv4($pinned)
            && extension_loaded('curl'), 503, 'Native identity network configuration is not ready.');

        try {
            // Explicit header only; Laravel's browser session guard is ignored.
            $token = $headers->extract($request->header('Authorization'));

            return $access->run(
                $token,
                $policy,
                time(),
                $organization,
                'organization.read',
                static function (Connection $db) use ($organization): JsonResponse {
                    $result = $db->table('organizations')
                        ->where('id', $organization)
                        ->first(['id', 'display_name', 'type', 'status']);
                    abort_unless($result !== null, 404);

                    return response()->json($result);
                },
            );
        } catch (DomainException) {
            abort(401, 'Authentication required.');
        }
    }
}
