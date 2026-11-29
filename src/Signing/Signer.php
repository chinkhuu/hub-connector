<?php

namespace Chinkhuu\HubConnector\Signing;

/**
 * Builds and signs the canonical form of a hub request.
 *
 * Both sides must use this class: the hub to sign, the site to verify.
 */
final class Signer
{
    public const VERSION = 'v1';

    public const HEADER_KEY = 'X-Hub-Key';

    public const HEADER_TIMESTAMP = 'X-Hub-Timestamp';

    public const HEADER_NONCE = 'X-Hub-Nonce';

    public const HEADER_SIGNATURE = 'X-Hub-Signature';

    /**
     * @param  array<string, mixed>  $query
     */
    public static function sign(
        string $secret,
        string $method,
        string $path,
        array $query,
        int $timestamp,
        string $nonce,
        string $body = '',
    ): string {
        return hash_hmac('sha256', self::payload($method, $path, $query, $timestamp, $nonce, $body), $secret);
    }

    /**
     * The exact string that gets signed.
     *
     * @param  array<string, mixed>  $query
     */
    public static function payload(
        string $method,
        string $path,
        array $query,
        int $timestamp,
        string $nonce,
        string $body = '',
    ): string {
        return implode("\n", [
            self::VERSION,
            strtoupper($method),
            '/'.ltrim($path, '/'),
            self::canonicalQuery($query),
            (string) $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);
    }

    /**
     * Query parameters sorted by name and RFC 3986 encoded, so the order and
     * encoding chosen by a client or proxy cannot change the signature.
     *
     * @param  array<string, mixed>  $query
     */
    public static function canonicalQuery(array $query): string
    {
        ksort($query, SORT_STRING);

        return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * The headers a client sends with a signed request.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, string>
     */
    public static function headers(
        string $keyId,
        string $secret,
        string $method,
        string $path,
        array $query = [],
        string $body = '',
        ?int $timestamp = null,
        ?string $nonce = null,
    ): array {
        $timestamp ??= time();
        $nonce ??= bin2hex(random_bytes(16));

        return [
            self::HEADER_KEY => $keyId,
            self::HEADER_TIMESTAMP => (string) $timestamp,
            self::HEADER_NONCE => $nonce,
            self::HEADER_SIGNATURE => self::sign($secret, $method, $path, $query, $timestamp, $nonce, $body),
        ];
    }
}
