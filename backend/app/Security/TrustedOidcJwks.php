<?php

declare(strict_types=1);

namespace App\Security;

use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use JsonException;
use Throwable;

/**
 * Trusted, bounded Keycloak JWKS fetcher.
 *
 * Native API activation requires an exact configured JWKS URL and an explicit
 * public IPv4 destination pin; DNS resolution cannot silently redirect the
 * request to internal addresses. TLS verification still uses the hostname.
 * Infrastructure MUST also enforce network egress restrictions.
 */
final class TrustedOidcJwks
{
    private const MAX_BYTES = 65536;
    private const CACHE_SECONDS = 60;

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

        // Keep offline/inactive verifier regression fixtures independent.
        if (config('foundation.native_api_enabled') !== true) {
            return $this->retrieve($url, $parts['host'], null);
        }

        $pinned = config('foundation.native_jwks_pinned_ip');
        if ($url !== config('foundation.native_keycloak_jwks_url')
            || !is_string($pinned)
            || !self::isPublicIpv4($pinned)
            || !extension_loaded('curl')
            || !defined('CURLOPT_RESOLVE')) {
            throw new DomainException('Trusted JWKS network configuration is not ready');
        }

        $id = hash('sha256', $url.'|'.$pinned);
        $key = 'oidc:jwks:'.$id;
        $cached = Cache::get($key);
        if (is_array($cached) && is_array($cached['keys'] ?? null)) {
            return $cached;
        }

        try {
            // Shared cache/database lock prevents a Keycloak fetch stampede.
            // Failed refresh does not reuse expired signing keys.
            return Cache::lock('oidc:jwks:lock:'.$id, 10)->block(6, function () use ($key, $url, $parts, $pinned): array {
                $fresh = Cache::get($key);
                if (is_array($fresh) && is_array($fresh['keys'] ?? null)) {
                    return $fresh;
                }
                $jwks = $this->retrieve($url, $parts['host'], $pinned);
                Cache::put($key, $jwks, self::CACHE_SECONDS);

                return $jwks;
            });
        } catch (Throwable $exception) {
            throw new DomainException('Unable to retrieve trusted JWKS', 0, $exception);
        }
    }

    public static function isPublicIpv4(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }

    private function retrieve(string $url, string $host, ?string $pinned): array
    {
        $options = [
            'allow_redirects' => false,
            'verify' => true,
            'proxy' => '',
            'stream' => true,
        ];
        if ($pinned !== null) {
            // Curl resolves only the pinned address, while preserving the
            // original hostname for HTTPS SNI and certificate validation.
            $options['curl'] = [
                CURLOPT_RESOLVE => [$host.':443:'.$pinned],
                CURLOPT_FRESH_CONNECT => true,
            ];
        }

        try {
            $response = Http::timeout(5)->connectTimeout(2)
                ->withoutRedirecting()->withOptions($options)->acceptJson()->get($url);
            if (!$response->successful()) {
                throw new DomainException('Unable to retrieve trusted JWKS');
            }

            // Stream no more than the 64 KiB budget plus one byte. Avoid an
            // unbounded response->body() allocation on a malicious server.
            $stream = $response->toPsrResponse()->getBody();
            if ($stream->isSeekable()) {
                // Synthetic PSR responses may already be positioned at EOF.
                // Real non-seekable HTTP streams remain read from their start.
                $stream->rewind();
            }
            $body = '';
            while (!$stream->eof() && strlen($body) <= self::MAX_BYTES) {
                $chunk = $stream->read(min(8192, self::MAX_BYTES + 1 - strlen($body)));
                if ($chunk === '') {
                    break;
                }
                $body .= $chunk;
            }
            if ($body === '' || strlen($body) > self::MAX_BYTES) {
                throw new DomainException('Invalid trusted JWKS size');
            }
            $decoded = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || !is_array($decoded['keys'] ?? null)
                || !array_is_list($decoded['keys'])
                || count($decoded['keys']) < 1 || count($decoded['keys']) > 32) {
                throw new DomainException('Invalid trusted JWKS');
            }

            return $decoded;
        } catch (JsonException $exception) {
            throw new DomainException('Invalid trusted JWKS JSON', 0, $exception);
        } catch (DomainException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new DomainException('Unable to retrieve trusted JWKS', 0, $exception);
        }
    }
}
