<?php

namespace Chinkhuu\HubConnector;

use Chinkhuu\HubConnector\Contracts\HubAdapter;
use Chinkhuu\HubConnector\Support\StreamReader;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

class HubConnector
{
    public const VERSION = '0.1.0';

    public const PROTOCOL = 1;

    public const MINIMUM_SECRET_LENGTH = 32;

    /**
     * @var array<string, Stream>|null
     */
    protected ?array $streams = null;

    public function __construct(
        protected Container $container,
        protected Repository $config,
    ) {}

    /**
     * Whether the connector may answer requests at all.
     */
    public function enabled(): bool
    {
        return (bool) $this->config->get('hub.enabled', true)
            && $this->keyId() !== ''
            && $this->secrets('read') !== []
            && $this->adapterClass() !== null;
    }

    public function keyId(): string
    {
        return trim((string) $this->config->get('hub.key_id'));
    }

    /**
     * The usable signing secrets of a scope; secrets that are too short are ignored.
     *
     * @return array<int, string>
     */
    public function secrets(string $scope): array
    {
        return array_values(array_filter(
            (array) $this->config->get("hub.secrets.{$scope}", []),
            fn (mixed $secret): bool => is_string($secret) && strlen($secret) >= self::MINIMUM_SECRET_LENGTH,
        ));
    }

    /**
     * @return array<int, string>
     */
    public function allowedIps(): array
    {
        return array_values(array_filter((array) $this->config->get('hub.allowed_ips', [])));
    }

    /**
     * @return class-string<HubAdapter>|null
     */
    public function adapterClass(): ?string
    {
        $class = $this->config->get('hub.adapter');

        return is_string($class) && is_subclass_of($class, HubAdapter::class) ? $class : null;
    }

    /**
     * @return array<string, Stream>
     */
    public function streams(): array
    {
        if ($this->streams !== null) {
            return $this->streams;
        }

        $class = $this->adapterClass();

        if ($class === null) {
            return $this->streams = [];
        }

        $streams = [];

        foreach ($this->container->make($class)->streams() as $stream) {
            $name = $stream->name();

            if (preg_match('/\A[a-z0-9_]+\z/', $name) !== 1) {
                throw new InvalidArgumentException("Hub stream name [{$name}] may only contain lowercase letters, digits and underscores.");
            }

            if (isset($streams[$name])) {
                throw new InvalidArgumentException("Hub stream [{$name}] is defined more than once.");
            }

            $streams[$name] = $stream;
        }

        return $this->streams = $streams;
    }

    public function stream(string $name): ?Stream
    {
        return $this->streams()[$name] ?? null;
    }

    public function reader(Stream $stream): StreamReader
    {
        return new StreamReader($stream, $this->timezone(), $this->currency());
    }

    public function timezone(): string
    {
        return (string) $this->config->get('app.timezone', 'UTC');
    }

    public function currency(): string
    {
        return (string) $this->config->get('hub.currency', 'MNT');
    }

    /**
     * What this site tells the hub about itself.
     *
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        return [
            'connector' => [
                'version' => self::VERSION,
                'protocol' => self::PROTOCOL,
            ],
            'site' => [
                'key' => $this->keyId(),
                'name' => (string) $this->config->get('app.name'),
                'url' => (string) $this->config->get('app.url'),
                'timezone' => $this->timezone(),
                'currency' => $this->currency(),
            ],
            'security' => [
                'ip_restricted' => $this->allowedIps() !== [],
            ],
            'streams' => array_values(array_map(fn (Stream $stream): array => [
                'name' => $stream->name(),
                'kind' => $stream->kind(),
                'description' => $stream->description(),
            ], $this->streams())),
            'actions' => [],
        ];
    }
}
