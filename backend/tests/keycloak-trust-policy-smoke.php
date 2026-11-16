<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Security\KeycloakTrustPolicy;

$issuer = 'https://identity.example.test/realms/li';
$audience = 'li-api';
$jwks = $issuer.'/protocol/openid-connect/certs';
$policy = new KeycloakTrustPolicy($issuer, $audience, $jwks);
if ($policy->jwksUrl !== $jwks) throw new RuntimeException('Valid realm rejected');
$prefixedIssuer = 'https://identity.example.test/auth/realms/li';
new KeycloakTrustPolicy($prefixedIssuer, $audience, $prefixedIssuer.'/protocol/openid-connect/certs');
foreach ([
    ['http://identity.example.test/realms/li', $audience, $jwks],
    ['https://identity.example.test/realms/../li', $audience, 'https://identity.example.test/realms/../li/protocol/openid-connect/certs'],
    ['https://identity.example.test/realms/%6ci', $audience, 'https://identity.example.test/realms/%6ci/protocol/openid-connect/certs'],
    ['https://identity.example.test/realms/li/', $audience, 'https://identity.example.test/realms/li/protocol/openid-connect/certs'],
    ['https://identity.example.test/realms/li//', $audience, 'https://identity.example.test/realms/li///protocol/openid-connect/certs'],
    ['https://identity.example.test/realms/li/other', $audience, 'https://identity.example.test/realms/li/other/protocol/openid-connect/certs'],
    [$issuer, '', $jwks],
    [$issuer, $audience, 'https://attacker.example/realms/li/protocol/openid-connect/certs'],
    [$issuer, $audience, 'https://identity.example.test/realms/other/protocol/openid-connect/certs'],
    [$issuer, $audience, 'https://identity.example.test/realms/li/protocol/openid-connect/certs?redirect=1'],
    [$issuer, $audience, 'https://127.0.0.1/realms/li/protocol/openid-connect/certs'],
] as $args) {
    try {
        new KeycloakTrustPolicy(...$args);
        throw new RuntimeException('Untrusted Keycloak configuration accepted');
    } catch (DomainException $expected) {
    }
}
$approved = new KeycloakTrustPolicy($issuer, $audience, $jwks, ['li-android', 'li-ios']);
if ($approved->nativeClientIds !== ['li-android', 'li-ios']) {
    throw new RuntimeException('Trusted native client allowlist rejected');
}
foreach ([
    ['li-android', 'li-android'],
    ['li-android', ''],
    ['li-android', 'bad client'],
    [123],
    [str_repeat('x', 129)],
    array_fill(0, 9, 'different-client'),
] as $invalidClients) {
    try {
        new KeycloakTrustPolicy($issuer, $audience, $jwks, $invalidClients);
        throw new RuntimeException('Untrusted native client configuration accepted');
    } catch (DomainException $expected) {
    }
}
$assured = new KeycloakTrustPolicy($issuer, $audience, $jwks, ['li-android'], 'urn:li:mfa');
if ($assured->requiredMfaAcr !== 'urn:li:mfa') {
    throw new RuntimeException('Keycloak MFA policy rejected');
}
foreach (['0', '1', 'bad acr', str_repeat('a', 129)] as $unsafeAcr) {
    try {
        new KeycloakTrustPolicy($issuer, $audience, $jwks, ['li-android'], $unsafeAcr);
        throw new RuntimeException('Unsafe MFA trust policy accepted');
    } catch (DomainException $expected) {
    }
}
echo "Keycloak trust policy: PASS\n";
