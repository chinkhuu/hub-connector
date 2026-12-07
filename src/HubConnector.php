<?php

namespace Chinkhuu\HubConnector;

use Chinkhuu\HubConnector\Contracts\AcceptsInput;
use Chinkhuu\HubConnector\Contracts\HasActions;
use Chinkhuu\HubConnector\Contracts\HubAdapter;
use Chinkhuu\HubConnector\Support\StreamReader;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

class HubConnector
{
    public const VERSION = '0.4.0';

    public const PROTOCOL = 1;

    public const MINIMUM_SECRET_LENGTH = 32;

    /**
     * @var array<string, Stream>|null
     */
    protected ?array $streams = null;

    /**
     * @var array<string, Action>|null
     */
    protected ?array $actions = null;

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

    /**
     * Whether the hub may run actions that change data on this site.
     *
     * Actions need a secret of their own: one that is shared with the read
     * scope would let anyone who can read also write, so it does not count.
     */
    public function actionsEnabled(): bool
    {
        $secrets = $this->secrets('action');

        return $secrets !== [] && array_intersect($secrets, $this->secrets('read')) === [];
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

    /**
     * The actions this site offers right now.
     *
     * @return array<string, Action>
     */
    public function actions(): array
    {
        return array_filter($this->definedActions(), fn (Action $action): bool => $action->enabled());
    }

    /**
     * Every action the adapter defines, including those that are switched off.
     *
     * @return array<string, Action>
     */
    public function definedActions(): array
    {
        if ($this->actions !== null) {
            return $this->actions;
        }

        $class = $this->adapterClass();

        if ($class === null || ! is_subclass_of($class, HasActions::class)) {
            return $this->actions = [];
        }

        $actions = [];

        foreach ($this->container->make($class)->actions() as $action) {
            $name = $action->name();

            if (preg_match('/\A[a-z0-9_]+\z/', $name) !== 1) {
                throw new InvalidArgumentException("Hub action name [{$name}] may only contain lowercase letters, digits and underscores.");
            }

            if (isset($actions[$name])) {
                throw new InvalidArgumentException("Hub action [{$name}] is defined more than once.");
            }

            if ($this->stream($action->stream()) === null) {
                throw new InvalidArgumentException("Hub action [{$name}] works on the stream [{$action->stream()}], which is not defined.");
            }

            $actions[$name] = $action;
        }

        return $this->actions = $actions;
    }

    public function action(string $name): ?Action
    {
        return $this->actions()[$name] ?? null;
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
                'actions_enabled' => $this->actionsEnabled(),
            ],
            'streams' => array_values(array_map(fn (Stream $stream): array => [
                'name' => $stream->name(),
                'kind' => $stream->kind(),
                'description' => $stream->description(),
            ], $this->streams())),
            'actions' => $this->actionsEnabled() ? array_values(array_map(fn (Action $action): array => [
                'name' => $action->name(),
                'stream' => $action->stream(),
                'description' => $action->description(),
                'input' => $action instanceof AcceptsInput ? array_keys($action->rules()) : [],
                'daily_limit' => $action->dailyLimit(),
            ], $this->actions())) : [],
        ];
    }
}
