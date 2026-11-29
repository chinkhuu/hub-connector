<?php

namespace Chinkhuu\HubConnector\Support;

/**
 * An opaque position in a stream: the key of the last row sent and, when
 * reading changes, the value of its cursor column.
 */
final class Cursor
{
    public function __construct(
        public readonly int|string $key,
        public readonly ?string $position = null,
    ) {}

    public function encode(): string
    {
        $payload = ['k' => $this->key];

        if ($this->position !== null) {
            $payload['t'] = $this->position;
        }

        return rtrim(strtr(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    public static function decode(string $value): ?self
    {
        $padded = str_pad($value, strlen($value) + (4 - strlen($value) % 4) % 4, '=');
        $json = base64_decode(strtr($padded, '-_', '+/'), true);

        if ($json === false) {
            return null;
        }

        $payload = json_decode($json, true);

        if (! is_array($payload)) {
            return null;
        }

        $key = $payload['k'] ?? null;
        $position = $payload['t'] ?? null;

        if ((! is_int($key) && ! is_string($key)) || $key === '') {
            return null;
        }

        if ($position !== null && (! is_string($position) || $position === '')) {
            return null;
        }

        return new self($key, $position);
    }
}
