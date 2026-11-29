<?php

namespace Chinkhuu\HubConnector\Http\Middleware;

use Chinkhuu\HubConnector\Http\HubResponse;
use Chinkhuu\HubConnector\HubConnector;
use Chinkhuu\HubConnector\Signing\Signer;
use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class VerifyHubSignature
{
    public function __construct(
        protected HubConnector $hub,
        protected Cache $cache,
        protected Config $config,
    ) {}

    /**
     * Accept the request only when the hub signed it recently, from an allowed address, and it was not seen before.
     */
    public function handle(Request $request, Closure $next, string $scope = 'read'): Response
    {
        // Checked first so an address outside the list learns nothing else about the connector.
        if (! $this->ipAllowed($request)) {
            return HubResponse::error('ip_not_allowed', 'This address may not call the hub connector.', 403);
        }

        $keyId = (string) $request->headers->get(Signer::HEADER_KEY, '');
        $timestamp = (string) $request->headers->get(Signer::HEADER_TIMESTAMP, '');
        $nonce = (string) $request->headers->get(Signer::HEADER_NONCE, '');
        $signature = (string) $request->headers->get(Signer::HEADER_SIGNATURE, '');

        if ($keyId === '' || $signature === '' || ! $this->validTimestamp($timestamp) || ! $this->validNonce($nonce)) {
            return HubResponse::error('invalid_credentials', 'The request is missing valid hub credentials.', 401);
        }

        if (! hash_equals($this->hub->keyId(), $keyId)) {
            return HubResponse::error('unknown_key', 'The hub key is not recognized.', 401);
        }

        $tolerance = max(1, (int) $this->config->get('hub.timestamp_tolerance', 120));

        if (abs(Carbon::now()->getTimestamp() - (int) $timestamp) > $tolerance) {
            return HubResponse::error('stale_timestamp', 'The request timestamp is outside the allowed window.', 401);
        }

        if (! $this->signatureMatches($request, $scope, (int) $timestamp, $nonce, $signature)) {
            return HubResponse::error('invalid_signature', 'The request signature does not match.', 401);
        }

        // Remember the nonce only after the signature is proven, so strangers cannot fill the cache.
        if (! $this->cache->add('hub:nonce:'.hash('sha256', $keyId.'|'.$nonce), true, $tolerance * 2 + 1)) {
            return HubResponse::error('replayed_request', 'This request was already received.', 401);
        }

        return $next($request);
    }

    protected function validTimestamp(string $timestamp): bool
    {
        return $timestamp !== '' && strlen($timestamp) <= 12 && ctype_digit($timestamp);
    }

    protected function validNonce(string $nonce): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{16,128}\z/', $nonce) === 1;
    }

    protected function ipAllowed(Request $request): bool
    {
        $allowed = $this->hub->allowedIps();

        if ($allowed === []) {
            return true;
        }

        $ip = $request->ip();

        return $ip !== null && IpUtils::checkIp($ip, $allowed);
    }

    protected function signatureMatches(Request $request, string $scope, int $timestamp, string $nonce, string $signature): bool
    {
        // The raw query string is parsed here because global middleware may trim or null the parsed input.
        parse_str((string) $request->server->get('QUERY_STRING', ''), $query);

        $payload = Signer::payload(
            $request->getMethod(),
            $request->getPathInfo(),
            $query,
            $timestamp,
            $nonce,
            (string) $request->getContent(),
        );

        foreach ($this->hub->secrets($scope) as $secret) {
            if (hash_equals(hash_hmac('sha256', $payload, $secret), $signature)) {
                return true;
            }
        }

        return false;
    }
}
