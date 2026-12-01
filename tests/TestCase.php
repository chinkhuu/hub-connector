<?php

namespace Chinkhuu\HubConnector\Tests;

use Chinkhuu\HubConnector\HubServiceProvider;
use Chinkhuu\HubConnector\Signing\Signer;
use Chinkhuu\HubConnector\Tests\Fixtures\Invoice;
use Chinkhuu\HubConnector\Tests\Fixtures\TestAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected const KEY_ID = 'test-site';

    protected const SECRET = 'current-secret-0123456789abcdef0123456789abcdef';

    protected const PREVIOUS_SECRET = 'previous-secret-0123456789abcdef0123456789abcdef';

    protected const ACTION_SECRET = 'action-secret-0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        // Midday in Ulaanbaatar, which is 04:00 UTC.
        $this->travelTo(Carbon::parse('2026-11-29 12:00:00'));
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [HubServiceProvider::class];
    }

    protected function getApplicationTimezone($app): string
    {
        return 'Asia/Ulaanbaatar';
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', env('DB_CONNECTION', 'testing'));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.name', 'Test Site');
        $app['config']->set('app.timezone', 'Asia/Ulaanbaatar');
        $app['config']->set('app.url', 'https://site.test');
        $app['config']->set('hub.key_id', self::KEY_ID);
        $app['config']->set('hub.secrets.read', [self::SECRET]);
        $app['config']->set('hub.adapter', TestAdapter::class);
        $app['config']->set('hub.cursor_lag', 0);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }

    /**
     * Call a hub endpoint the way the hub would, optionally breaking one part of the signature.
     *
     * @param  array<string, string>  $query
     * @param  array{key?: string, secret?: string, timestamp?: int, nonce?: string, signed_path?: string, signed_query?: array<string, string>, raw_query?: string}  $overrides
     */
    protected function signedGet(string $path, array $query = [], array $overrides = []): TestResponse
    {
        $headers = Signer::headers(
            $overrides['key'] ?? self::KEY_ID,
            $overrides['secret'] ?? self::SECRET,
            'GET',
            $overrides['signed_path'] ?? $path,
            $overrides['signed_query'] ?? $query,
            '',
            $overrides['timestamp'] ?? Carbon::now()->getTimestamp(),
            $overrides['nonce'] ?? null,
        );

        $queryString = $overrides['raw_query'] ?? Signer::canonicalQuery($query);

        return $this->get($path.($queryString === '' ? '' : '?'.$queryString), $headers);
    }

    /**
     * Ask the site to run an action the way the hub would, optionally breaking one part of the request.
     *
     * @param  array<string, mixed>  $body
     * @param  array{secret?: string, nonce?: string, sent_body?: string}  $overrides
     */
    protected function signedPost(string $path, array $body = [], array $overrides = []): TestResponse
    {
        $json = (string) json_encode($body);

        $headers = Signer::headers(
            self::KEY_ID,
            $overrides['secret'] ?? self::ACTION_SECRET,
            'POST',
            $path,
            [],
            $json,
            Carbon::now()->getTimestamp(),
            $overrides['nonce'] ?? null,
        );

        return $this->call(
            'POST',
            $path,
            server: $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json']),
            content: $overrides['sent_body'] ?? $json,
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function pendingInvoice(array $attributes = []): Invoice
    {
        return Invoice::query()->create($attributes + [
            'amount' => '9900.00',
            'status' => 'PENDING',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function paidInvoice(array $attributes = []): Invoice
    {
        return Invoice::query()->create($attributes + [
            'amount' => '9900.00',
            'status' => 'PAID',
            'paid_at' => Carbon::now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function expense(array $attributes = []): int
    {
        return DB::table('expenses')->insertGetId($attributes + [
            'amount' => '50000.00',
            'date' => '2026-11-28',
            'category' => 'ads',
            'created_at' => '2026-11-28 09:00:00',
            'updated_at' => '2026-11-28 09:00:00',
        ]);
    }
}
