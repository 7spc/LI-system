<?php

declare(strict_types=1);

namespace App\Security;

use DomainException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use JsonException;
use Throwable;

/**
 * Inactive RS256 access-token verifier backed by maintained JOSE primitives.
 * Trusted JWKS must be fetched from the server-configured Keycloak issuer.
 * This class exposes no native bearer route and never grants tenant access.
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
        // Require canonical compact JWT encoding at the trust boundary.
        $this->decodeBase64($body);
        $this->decodeBase64($signature);

        if (($header['alg'] ?? null) !== 'RS256'
            || isset($header['jku']) || isset($header['jwk'])
            || isset($header['x5u']) || isset($header['crit'])) {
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

        if (!is_string($key['n'] ?? null) || !is_string($key['e'] ?? null)) {
            throw new DomainException('Invalid RSA key');
        }
        $n = $this->decodeBase64($key['n']);
        $e = $this->decodeBase64($key['e']);
        $exponent = 0;
        foreach (str_split($e) as $byte) {
            $exponent = ($exponent << 8) | ord($byte);
        }
        if (strlen($n) < 256 || strlen($n) > 1024 || ord($n[0]) === 0
            || strlen($e) < 1 || strlen($e) > 4
            || (strlen($e) > 1 && ord($e[0]) === 0)
            || $exponent < 3 || ($exponent & 1) === 0) {
            throw new DomainException('Invalid RSA key');
        }

        // Signature verification, RSA key parsing, algorithm/key binding and
        // standard temporal checks belong to the maintained JWT library.
        // We preselect exactly one trusted RSA RS256 key so the library cannot
        // accept a different algorithm from a mixed-algorithm JWKS.
        try {
            $claims = (array) JWT::decode($token, JWK::parseKeySet(['keys' => [$key]], 'RS256'));
        } catch (Throwable $exception) {
            // Do not return token contents or provider/key details to callers.
            throw new DomainException('Invalid access token', 0, $exception);
        }

        $aud = $claims['aud'] ?? null;
        if (($claims['iss'] ?? null) !== $issuer
            || !(is_string($aud) ? hash_equals($audience, $aud) : (is_array($aud) && in_array($audience, $aud, true)))
            || !is_string($claims['sub'] ?? null) || $claims['sub'] === ''
            || !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
            || !is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 60
            || $claims['iat'] > $claims['exp'] || $claims['exp'] - $claims['iat'] > 3600
            || $claims['iat'] < $now - 3600
            || (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + 60
                || $claims['nbf'] > $claims['exp']))) {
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
}
