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
echo "OIDC verifier signature/claims smoke: PASS\n";
