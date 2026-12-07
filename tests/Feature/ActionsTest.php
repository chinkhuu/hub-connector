<?php

namespace Chinkhuu\HubConnector\Tests\Feature;

use Chinkhuu\HubConnector\Tests\Fixtures\ActionAdapter;
use Chinkhuu\HubConnector\Tests\Fixtures\Invoice;
use Chinkhuu\HubConnector\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;

class ActionsTest extends TestCase
{
    private const PATH = '/_hub/v1/actions/check_payment';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('hub.adapter', ActionAdapter::class);
        $app['config']->set('hub.secrets.action', [self::ACTION_SECRET]);
    }

    public function test_an_action_changes_the_row_and_returns_it_as_the_hub_will_store_it(): void
    {
        $invoice = $this->pendingInvoice(['qpay_invoice_id' => 'settled-1', 'email' => 'bat@example.com', 'created_at' => '2026-11-28 10:00:00']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id])
            ->assertOk()
            ->assertJsonPath('action', 'check_payment')
            ->assertJsonPath('stream', 'orders')
            ->assertJsonPath('id', (string) $invoice->id)
            ->assertJsonPath('outcome', 'paid')
            ->assertJsonPath('changed', true)
            ->assertJsonPath('row.id', (string) $invoice->id)
            ->assertJsonPath('row.status', 'paid')
            ->assertJsonPath('row.occurred_at', '2026-11-29T04:00:00Z')
            ->assertJsonPath('row.customer.email', 'bat@example.com');

        $this->assertSame('PAID', $invoice->refresh()->status);
    }

    public function test_an_action_that_finds_nothing_to_do_leaves_the_row_alone(): void
    {
        $invoice = $this->pendingInvoice(['qpay_invoice_id' => 'open-1']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id])
            ->assertOk()
            ->assertJsonPath('outcome', 'unpaid')
            ->assertJsonPath('changed', false)
            ->assertJsonPath('message', 'The provider has no payment for this invoice.')
            ->assertJsonPath('row.status', 'pending');

        $this->assertSame('PENDING', $invoice->refresh()->status);
    }

    public function test_an_action_on_a_row_that_does_not_exist_returns_no_row(): void
    {
        $this->signedPost(self::PATH, ['id' => '999'])
            ->assertOk()
            ->assertJsonPath('outcome', 'not_found')
            ->assertJsonPath('row', null);
    }

    /**
     * @param  array<int, string>  $secrets
     */
    #[DataProvider('unusableActionSecrets')]
    public function test_action_routes_do_not_exist_without_a_secret_of_their_own(array $secrets): void
    {
        config(['hub.secrets.action' => $secrets]);
        $invoice = $this->pendingInvoice(['qpay_invoice_id' => 'settled-1']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id], ['secret' => $secrets[0] ?? self::SECRET])
            ->assertNotFound();

        $this->assertSame('PENDING', $invoice->refresh()->status);
    }

    /**
     * @return array<string, array{0: array<int, string>}>
     */
    public static function unusableActionSecrets(): array
    {
        return [
            'not set' => [[]],
            'too short' => [['short-secret']],
            'the same as the read secret' => [[self::SECRET]],
        ];
    }

    public function test_the_read_secret_cannot_sign_an_action(): void
    {
        $invoice = $this->pendingInvoice(['qpay_invoice_id' => 'settled-1']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id], ['secret' => self::SECRET])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_signature');

        $this->assertSame('PENDING', $invoice->refresh()->status);
    }

    public function test_the_action_secret_cannot_read(): void
    {
        $this->signedGet('/_hub/v1/streams/orders', [], ['secret' => self::ACTION_SECRET])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_signature');
    }

    public function test_changing_the_body_after_signing_is_rejected(): void
    {
        $signed = $this->pendingInvoice(['qpay_invoice_id' => 'open-1']);
        $target = $this->pendingInvoice(['qpay_invoice_id' => 'settled-1']);

        $this->signedPost(self::PATH, ['id' => (string) $signed->id], ['sent_body' => (string) json_encode(['id' => (string) $target->id])])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_signature');

        $this->assertSame('PENDING', $target->refresh()->status);
    }

    public function test_the_same_action_request_cannot_be_sent_twice(): void
    {
        $invoice = $this->pendingInvoice(['qpay_invoice_id' => 'open-1']);
        $nonce = str_repeat('a', 32);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id], ['nonce' => $nonce])->assertOk();

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id], ['nonce' => $nonce])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'replayed_request');
    }

    public function test_an_unknown_action_and_a_missing_row_key_are_refused(): void
    {
        $this->signedPost('/_hub/v1/actions/refund', ['id' => '1'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'unknown_action');

        $this->signedPost(self::PATH, [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_request');
    }

    public function test_a_failing_action_is_reported_without_leaking_why(): void
    {
        $invoice = $this->pendingInvoice();

        $response = $this->signedPost('/_hub/v1/actions/explode', ['id' => (string) $invoice->id]);

        $response->assertStatus(500)->assertJsonPath('error.code', 'action_failed');
        $this->assertStringNotContainsString('hunter2', (string) $response->getContent());
    }

    public function test_action_calls_have_their_own_rate_limit(): void
    {
        config(['hub.action_rate_limit' => 2]);
        $invoice = $this->pendingInvoice(['qpay_invoice_id' => 'open-1']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id])->assertOk();
        $this->signedPost(self::PATH, ['id' => (string) $invoice->id])->assertOk();
        $this->signedPost(self::PATH, ['id' => (string) $invoice->id])->assertTooManyRequests();
    }

    public function test_manifest_lists_the_actions_only_while_they_can_be_called(): void
    {
        $this->signedGet('/_hub/v1/manifest')
            ->assertOk()
            ->assertJsonPath('security.actions_enabled', true)
            ->assertJsonPath('actions', [
                ['name' => 'check_payment', 'stream' => 'orders', 'description' => 'Ask the provider whether the invoice was paid', 'input' => [], 'daily_limit' => null],
                ['name' => 'explode', 'stream' => 'orders', 'description' => null, 'input' => [], 'daily_limit' => null],
            ]);

        config(['hub.secrets.action' => []]);

        $this->signedGet('/_hub/v1/manifest')
            ->assertOk()
            ->assertJsonPath('security.actions_enabled', false)
            ->assertJsonPath('actions', []);
    }

    public function test_secret_command_can_print_an_action_secret(): void
    {
        Artisan::call('hub:secret', ['--action' => true]);

        $this->assertMatchesRegularExpression('/^HUB_ACTION_SECRET=[a-f0-9]{64}$/m', Artisan::output());
    }

    public function test_check_command_says_whether_actions_are_switched_on(): void
    {
        Invoice::query()->create(['amount' => '9900.00', 'status' => 'PAID', 'paid_at' => '2026-11-28 10:00:00']);
        $this->pendingInvoice(['amount' => '4900.00']);

        Artisan::call('hub:check');
        $output = Artisan::output();

        $this->assertStringContainsString('enabled: check_payment, explode', $output);
        $this->assertMatchesRegularExpression('/orders\s*\|\s*revenue\s*\|\s*2\s*\|\s*14,800\s*\|\s*1\s*\|\s*9,900/', $output);

        config(['hub.secrets.action' => []]);

        Artisan::call('hub:check');
        $this->assertStringContainsString('set HUB_ACTION_SECRET to switch on', Artisan::output());
    }
}
