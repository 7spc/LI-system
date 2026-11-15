<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Security\KeycloakTrustPolicy;

$issuer = 'https://identity.example.test/realms/li';
$audience = 'li-api';
$jwks = $issuer.'/protocol/openid-connect/certs';
$policy = new KeycloakTrustPolicy($issuer, $audience, $jwks);
if ($policy->jwksUrl !== $jwks) throw new RuntimeException('Valid realm rejected');
foreach ([
    ['http://identity.example.test/realms/li', $audience, $jwks],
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
echo "Keycloak trust policy: PASS\n";
