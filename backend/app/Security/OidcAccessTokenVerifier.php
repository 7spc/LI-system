<?php

declare(strict_types=1);

namespace App\Security;

use DomainException;
use JsonException;

/**
 * Strict RS256 access-token verifier using pre-fetched trusted issuer JWKS.
 * Caller must fetch/cache keys over trusted HTTPS and bind the verified subject
 * to a current local user and tenant membership before granting any permission.
 * This class intentionally exposes no API routes.
 */
final class OidcAccessTokenVerifier
{
    public function verify(string $token, array $jwks, string $issuer, string $audience, int $now): array
    {
        if (strlen($token) > 16384 || substr_count($token, '.') !== 2) {
            throw new DomainException('Invalid access token');
        }

        [$head, $body, $signature] = explode('.', $token);
        $header = $this->decodeJson($head);
        $claims = $this->decodeJson($body);
        if (($header['alg'] ?? null) !== 'RS256' || ($header['typ'] ?? null) === 'none' || isset($header['jku']) || isset($header['jwk']) || isset($header['x5u'])) {
            throw new DomainException('Unsupported token header');
        }
        if (isset($header['typ']) && !in_array($header['typ'], ['JWT', 'at+jwt'], true)) {
            throw new DomainException('Invalid token type');
        }
        $kid = $header['kid'] ?? null;
        if (!is_string($kid) || $kid === '' || strlen($kid) > 256) {
            throw new DomainException('Missing key identifier');
        }

        if (!is_array($jwks['keys'] ?? null) || count($jwks['keys']) > 32) {
            throw new DomainException('Invalid trusted key set');
        }
        $matching = array_values(array_filter($jwks['keys'], static fn ($key): bool =>
            is_array($key) && ($key['kid'] ?? null) === $kid && ($key['kty'] ?? null) === 'RSA'
            && ($key['use'] ?? 'sig') === 'sig' && ($key['alg'] ?? 'RS256') === 'RS256'
            && (!isset($key['key_ops']) || $key['key_ops'] === ['verify'])
        ));
        if (count($matching) !== 1) {
            throw new DomainException('Untrusted signing key');
        }
        $key = $matching[0];
        $n = $this->decodeBase64($key['n'] ?? '');
        $e = $this->decodeBase64($key['e'] ?? '');
        if (strlen($n) < 256 || strlen($n) > 1024 || strlen($e) < 1 || strlen($e) > 4
            || (ord($e[strlen($e) - 1]) & 1) === 0 || $e === "\x01") {
            throw new DomainException('Invalid RSA key');
        }
        $rsa = $this->derSequence($this->derInteger($n).$this->derInteger($e));
        $algorithm = hex2bin('300d06092a864886f70d0101010500');
        $spki = $this->derSequence($algorithm."\x03".$this->derLength(strlen($rsa) + 1)."\x00".$rsa);
        $publicKey = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n");
        if ($publicKey === false || openssl_verify($head.'.'.$body, $this->decodeBase64($signature), $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            throw new DomainException('Invalid token signature');
        }
        $aud = $claims['aud'] ?? null;
        if (($claims['iss'] ?? null) !== $issuer || !(is_string($aud) ? hash_equals($audience, $aud) : (is_array($aud) && in_array($audience, $aud, true)))
            || !is_string($claims['sub'] ?? null) || $claims['sub'] === ''
            || !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
            || !is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 60
            || $claims['iat'] > $claims['exp'] || $claims['exp'] - $claims['iat'] > 3600
            || $claims['iat'] < $now - 3600
            || (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + 60 || $claims['nbf'] > $claims['exp']))) {
            throw new DomainException('Invalid token claims');
        }
        return $claims;
    }

    private function decodeJson(string $part): array
    {
        try {
            $decoded = json_decode($this->decodeBase64($part), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('Invalid token JSON', 0, $exception);
        }
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new DomainException('Invalid JSON object');
        }
        return $decoded;
    }

    private function decodeBase64(string $part): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/D', $part)) {
            throw new DomainException('Invalid base64url');
        }
        $decoded = base64_decode(strtr($part, '-_', '+/'), true);
        if ($decoded === false || rtrim(strtr(base64_encode($decoded), '+/', '-_'), '=') !== $part) {
            throw new DomainException('Noncanonical base64url');
        }
        return $decoded;
    }

    private function derInteger(string $value): string
    {
        $value = ltrim($value, "\x00");
        if ($value === '') {
            throw new DomainException('Invalid RSA integer');
        }
        if (ord($value[0]) >= 128) {
            $value = "\x00".$value;
        }
        return "\x02".$this->derLength(strlen($value)).$value;
    }

    private function derSequence(string $content): string
    {
        return "\x30".$this->derLength(strlen($content)).$content;
    }

    private function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }
        if ($length < 256) {
            return "\x81".chr($length);
        }
        return "\x82".pack('n', $length);
    }
}
