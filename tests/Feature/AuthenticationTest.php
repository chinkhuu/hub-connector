<?php

namespace Chinkhuu\HubConnector\Tests\Feature;

use Chinkhuu\HubConnector\Tests\TestCase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

class AuthenticationTest extends TestCase
{
    public function test_a_correctly_signed_request_is_accepted(): void
    {
        $this->signedGet('/_hub/v1/health')
            ->assertOk()
            ->assertExactJson([
                'ok' => true,
                'version' => '0.3.0',
                'server_time' => '2026-11-29T04:00:00Z',
            ]);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    #[DataProvider('incompleteConfigurations')]
    public function test_routes_do_not_exist_until_the_connector_is_fully_configured(array $config): void
    {
        config($config);

        $this->signedGet('/_hub/v1/health')->assertNotFound();
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function incompleteConfigurations(): array
    {
        return [
            'switched off' => [['hub.enabled' => false]],
            'no key id' => [['hub.key_id' => null]],
            'no secret' => [['hub.secrets.read' => []]],
            'secret shorter than 32 characters' => [['hub.secrets.read' => ['too-short-secret']]],
            'no adapter' => [['hub.adapter' => null]],
            'adapter that is not a hub adapter' => [['hub.adapter' => stdClass::class]],
        ];
    }

    public function test_a_request_without_credentials_is_rejected(): void
    {
        $this->get('/_hub/v1/health')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_credentials');
    }

    public function test_an_unknown_key_is_rejected(): void
    {
        $this->signedGet('/_hub/v1/health', [], ['key' => 'another-site'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unknown_key');
    }

    #[DataProvider('expiredOffsets')]
    public function test_a_timestamp_outside_the_window_is_rejected(int $offset): void
    {
        $this->signedGet('/_hub/v1/health', [], ['timestamp' => Carbon::now()->getTimestamp() + $offset])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'stale_timestamp');
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function expiredOffsets(): array
    {
        return [
            'too old' => [-121],
            'too far in the future' => [121],
        ];
    }

    public function test_a_timestamp_at_the_edge_of_the_window_is_accepted(): void
    {
        $this->signedGet('/_hub/v1/health', [], ['timestamp' => Carbon::now()->getTimestamp() - 120])->assertOk();
    }

    public function test_a_signature_made_with_another_secret_is_rejected(): void
    {
        $this->signedGet('/_hub/v1/health', [], ['secret' => 'attacker-secret-0123456789abcdef0123456789'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_signature');
    }

    public function test_changing_the_query_after_signing_is_rejected(): void
    {
        $this->signedGet('/_hub/v1/streams/invoices', ['limit' => '1000'], ['signed_query' => ['limit' => '1']])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_signature');
    }

    public function test_a_signature_for_one_endpoint_cannot_be_used_on_another(): void
    {
        $this->signedGet('/_hub/v1/manifest', [], ['signed_path' => '/_hub/v1/health'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_signature');
    }

    public function test_the_same_request_cannot_be_sent_twice(): void
    {
        $nonce = 'nonce-0123456789abcdef';

        $this->signedGet('/_hub/v1/health', [], ['nonce' => $nonce])->assertOk();

        $this->signedGet('/_hub/v1/health', [], ['nonce' => $nonce])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'replayed_request');
    }

    public function test_a_rejected_signature_does_not_use_up_the_nonce(): void
    {
        $nonce = 'nonce-0123456789abcdef';

        $this->signedGet('/_hub/v1/health', [], ['nonce' => $nonce, 'secret' => 'attacker-secret-0123456789abcdef0123456789'])
            ->assertUnauthorized();

        $this->signedGet('/_hub/v1/health', [], ['nonce' => $nonce])->assertOk();
    }

    public function test_the_previous_secret_still_works_during_rotation(): void
    {
        config(['hub.secrets.read' => [self::SECRET, self::PREVIOUS_SECRET]]);

        $this->signedGet('/_hub/v1/health', [], ['secret' => self::PREVIOUS_SECRET])->assertOk();
    }

    public function test_only_allowed_addresses_may_call_when_a_list_is_configured(): void
    {
        config(['hub.allowed_ips' => ['203.0.113.0/24', '198.51.100.7']]);

        $this->signedGet('/_hub/v1/health')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ip_not_allowed');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->signedGet('/_hub/v1/health')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->signedGet('/_hub/v1/health')
            ->assertOk();
    }

    public function test_an_address_outside_the_list_is_turned_away_before_anything_else_is_checked(): void
    {
        config(['hub.allowed_ips' => ['203.0.113.0/24']]);

        $this->get('/_hub/v1/health')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'ip_not_allowed');
    }

    public function test_parameters_may_arrive_in_any_order(): void
    {
        $query = ['from' => '2026-11-01', 'to' => '2026-11-30'];

        $this->signedGet('/_hub/v1/streams/invoices/summary', $query, ['raw_query' => 'to=2026-11-30&from=2026-11-01'])
            ->assertOk();
    }

    public function test_calls_are_rate_limited_per_address(): void
    {
        config(['hub.rate_limit' => 2]);

        $this->signedGet('/_hub/v1/health')->assertOk();
        $this->signedGet('/_hub/v1/health')->assertOk();
        $this->signedGet('/_hub/v1/health')->assertTooManyRequests();
    }
}
