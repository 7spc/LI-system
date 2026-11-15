<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Security\OidcAccessTokenVerifier;

function b64(string $value): string { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); }
$key = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if ($key === false) throw new RuntimeException('RSA fixture failed');
$details = openssl_pkey_get_details($key);
if (!is_array($details)) throw new RuntimeException('RSA details failed');
$jwks = ['keys'=>[['kid'=>'test','kty'=>'RSA','alg'=>'RS256','use'=>'sig','n'=>b64($details['rsa']['n']),'e'=>b64($details['rsa']['e'])]]];
$now=time();$issuer='https://identity.example.test/realms/li';$audience='li-api';
$header=b64(json_encode(['alg'=>'RS256','typ'=>'JWT','kid'=>'test'],JSON_THROW_ON_ERROR));
$claims=['iss'=>$issuer,'aud'=>$audience,'sub'=>'test-sub','iat'=>$now,'exp'=>$now+120];
$sign=function(array $claims) use ($header,$key): string {
    $body=b64(json_encode($claims,JSON_THROW_ON_ERROR));
    $input=$header.'.'.$body;
    if (!openssl_sign($input,$signature,$key,OPENSSL_ALGO_SHA256)) throw new RuntimeException('Signing failed');
    return $input.'.'.b64($signature);
};
$verifier=new OidcAccessTokenVerifier();
$valid=$sign($claims);
if ($verifier->verify($valid,$jwks,$issuer,$audience,$now)['sub']!=='test-sub') throw new RuntimeException('Valid token rejected');
foreach ([
    [$valid,$jwks,$issuer,'other-audience',$now],
    [$sign([...$claims,'exp'=>$now-1]),$jwks,$issuer,$audience,$now],
    [$sign([...$claims,'iss'=>'https://attacker.example']),$jwks,$issuer,$audience,$now],
    [substr($valid,0,-2).'zz',$jwks,$issuer,$audience,$now],
    [$valid,['keys'=>[]],$issuer,$audience,$now],
] as $case) {
    try { $verifier->verify(...$case); throw new RuntimeException('Invalid token accepted'); }
    catch (DomainException $expected) {}
}

// Adversarial claim checks: reject tokens that cannot be trusted for identity.
foreach ([
    ['sub' => ''],
    ['aud' => 'other-client'],
    ['iat' => $now + 3600],
    ['nbf' => $now + 3600],
    ['exp' => 'never'],
    ['iss' => 'https://other-issuer.example'],
    ['exp' => $now + 7200],
    ['iat' => $now - 7200],
    ['iat' => $now + 120, 'exp' => $now + 60],
    ['nbf' => $now + 100, 'exp' => $now + 70],
] as $override) {
    try {
        $verifier->verify($sign([...$claims, ...$override]), $jwks, $issuer, $audience, $now);
        throw new RuntimeException('Invalid identity claims accepted: '.implode(',', array_keys($override)));
    } catch (DomainException $expected) {
    }
}
// Reject oversized or misuse-marked RSA JWKs before OpenSSL processing.
foreach ([
    ['keys' => array_fill(0, 33, $jwks['keys'][0])],
    ['keys' => [[...$jwks['keys'][0], 'key_ops' => ['sign']]]],
    ['keys' => [[...$jwks['keys'][0], 'n' => b64(str_repeat('A', 1025))]]],
    ['keys' => [[...$jwks['keys'][0], 'e' => b64("\x02")]]],
    ['keys' => [[...$jwks['keys'][0], 'e' => b64("\x01")]]],
] as $untrustedKeys) {
    try {
        $verifier->verify($valid, $untrustedKeys, $issuer, $audience, $now);
        throw new RuntimeException('Untrusted RSA key accepted');
    } catch (DomainException $expected) {
    }
}
// Validly signed hostile JOSE headers still must fail before any key selection.
$signHeader = static function (array $unsafeHeader) use ($claims, $key): string {
    $head = b64(json_encode($unsafeHeader, JSON_THROW_ON_ERROR));
    $body = b64(json_encode($claims, JSON_THROW_ON_ERROR));
    $input = $head.'.'.$body;
    if (!openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Header fixture signing failed');
    }
    return $input.'.'.b64($signature);
};
foreach ([
    ['alg' => 'none', 'kid' => 'test'],
    ['alg' => 'HS256', 'kid' => 'test'],
    ['alg' => 'RS256', 'kid' => 'test', 'jku' => 'https://attacker.example/keys'],
    ['alg' => 'RS256', 'kid' => 'test', 'crit' => ['unknown-extension']],
    ['alg' => 'RS256', 'kid' => 'test', 'typ' => 'id+jwt'],
    ['alg' => 'RS256', 'kid' => 'nonexistent'],
] as $unsafeHeader) {
    try {
        $verifier->verify($signHeader($unsafeHeader), $jwks, $issuer, $audience, $now);
        throw new RuntimeException('Untrusted signed JOSE header accepted');
    } catch (DomainException $expected) {
    }
}
foreach ([
    ['keys' => [$jwks['keys'][0], $jwks['keys'][0]]],
    ['keys' => [[...$jwks['keys'][0], 'd' => 'private-key-must-never-be-used']]],
    ['keys' => [[...$jwks['keys'][0], 'e' => b64("\x00\x03")]]],
    ['keys' => [[...$jwks['keys'][0], 'n' => b64("\x00".$details['rsa']['n'])]]],
] as $unsafeJwks) {
    try {
        $verifier->verify($valid, $unsafeJwks, $issuer, $audience, $now);
        throw new RuntimeException('Unsafe RSA JWKS accepted');
    } catch (DomainException $expected) {
    }
}

// Malformed JSON must fail with the verifier's DomainException contract.
$malformedHeader = b64('{');
$malformedPayload = b64('{');
foreach ([$malformedHeader.'.'.explode('.', $valid)[1].'.'.explode('.', $valid)[2], $header.'.'.$malformedPayload.'.'.explode('.', $valid)[2]] as $malformed) {
    try {
        $verifier->verify($malformed, $jwks, $issuer, $audience, $now);
        throw new RuntimeException('Malformed JSON accepted');
    } catch (DomainException $expected) {
    }
}
echo "OIDC verifier signature/claims smoke: PASS\n";
