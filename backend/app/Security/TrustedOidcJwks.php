<?php

declare(strict_types=1);

namespace App\Security;

use DomainException;
use Illuminate\Support\Facades\Http;

/**
 * Fetch keys only from an explicitly configured, HTTPS Keycloak endpoint.
 * Never derive the endpoint from JWT headers, claims, or request parameters.
 */
final class TrustedOidcJwks
{
    public function fetch(string $url): array
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !is_string($parts['host'] ?? null)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || isset($parts['query']) || isset($parts['port'])
            || filter_var($parts['host'], FILTER_VALIDATE_IP)) {
            throw new DomainException('JWKS endpoint must be a configured HTTPS hostname');
        }
        // Deployment must additionally enforce egress DNS/IP allowlists to
        // protect against DNS rebinding and private-network SSRF.
        $response = Http::timeout(5)->connectTimeout(2)->withoutRedirecting()
            ->acceptJson()->get($url);
        if (!$response->successful() || strlen($response->body()) > 65536) {
            throw new DomainException('Unable to retrieve trusted JWKS');
        }
        $json = $response->json();
        if (!is_array($json) || !is_array($json['keys'] ?? null)
            || count($json['keys']) > 32) {
            throw new DomainException('Invalid trusted JWKS');
        }
        return $json;
    }
}
