<?php

declare(strict_types=1);

return [
    'absolute_session_seconds' => 28800,
    'step_up_seconds' => 300,
    // Must match owner-managed web_login_mode_state; changing this flag cannot advance the epoch.
    // Disabled until the separate login UI, rollout and independent review are complete.
    'web_realm_separation_enabled' => env('LI_WEB_REALM_SEPARATION_ENABLED', false),
    // Test harness may opt in via config(); never controlled by a deployment env variable.
    'scoped_recovery_test_enabled' => false,
    // Explicit synthetic transition rehearsal only; never an environment toggle.
    'scoped_recovery_transition_test_enabled' => false,
    // Separate opt-in for the synthetic persistent-mode rehearsal.
    'recovery_mode_fence_test_enabled' => false,
    // Synthetic process snapshot only; never read from user input or refreshed automatically.
    'recovery_mode_expected_epoch' => null,
    // Offline synthetic role-change rehearsal; no public or console entry point.
    'platform_role_lifecycle_test_enabled' => false,
    'frontend_url' => env('FRONTEND_URL', env('APP_URL')),

    // Native API remains off until the realm, clients, assurance and network
    // gates are reviewed on real staging infrastructure. Config-cache safe.
    'native_api_enabled' => env('LI_NATIVE_API_ENABLED', false),
    'native_required_mfa_acr' => env('LI_KEYCLOAK_REQUIRED_MFA_ACR', ''),
    'native_keycloak_issuer' => env('LI_KEYCLOAK_ISSUER', ''),
    'native_keycloak_audience' => env('LI_KEYCLOAK_API_AUDIENCE', ''),
    'native_keycloak_jwks_url' => env('LI_KEYCLOAK_JWKS_URL', ''),
    'native_jwks_pinned_ip' => env('LI_KEYCLOAK_JWKS_PINNED_IPV4', ''),
    'native_keycloak_clients' => env('LI_KEYCLOAK_NATIVE_CLIENT_IDS', ''),
];
