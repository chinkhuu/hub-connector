<?php

namespace Chinkhuu\HubConnector\Tests\Feature;

use Chinkhuu\HubConnector\Tests\Fixtures\InputActionAdapter;
use Chinkhuu\HubConnector\Tests\Fixtures\ResendAction;
use Chinkhuu\HubConnector\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;

class ActionInputTest extends TestCase
{
    private const PATH = '/_hub/v1/actions/resend';

    protected function setUp(): void
    {
        parent::setUp();

        ResendAction::$received = null;
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('hub.adapter', InputActionAdapter::class);
        $app['config']->set('hub.secrets.action', [self::ACTION_SECRET]);
    }

    public function test_an_action_receives_the_input_it_asked_for_and_nothing_else(): void
    {
        $invoice = $this->paidInvoice(['email' => 'wrong@example.com']);

        $this->signedPost(self::PATH, [
            'id' => (string) $invoice->id,
            'input' => ['email' => 'right@example.com', 'note' => 'typo', 'status' => 'PENDING'],
        ])
            ->assertOk()
            ->assertJsonPath('action', 'resend')
            ->assertJsonPath('outcome', 'sent')
            ->assertJsonPath('changed', true)
            ->assertJsonPath('row.customer.email', 'right@example.com');

        $this->assertSame(['email' => 'right@example.com', 'note' => 'typo'], ResendAction::$received);
        $this->assertSame('right@example.com', $invoice->refresh()->email);
        $this->assertSame('PAID', $invoice->status);
    }

    public function test_input_that_breaks_the_actions_rules_is_refused_before_the_action_runs(): void
    {
        $invoice = $this->paidInvoice(['email' => 'wrong@example.com']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id, 'input' => ['email' => 'not-an-address']])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_input')
            ->assertJsonPath('error.message', 'The email field must be a valid email address.');

        $this->assertNull(ResendAction::$received);
        $this->assertSame('wrong@example.com', $invoice->refresh()->email);
    }

    public function test_an_action_that_needs_input_is_refused_when_none_is_sent(): void
    {
        $invoice = $this->paidInvoice(['email' => 'wrong@example.com']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_input')
            ->assertJsonPath('error.message', 'The email field is required.');

        $this->assertNull(ResendAction::$received);
    }

    public function test_input_that_is_not_an_object_is_refused(): void
    {
        $invoice = $this->paidInvoice(['email' => 'wrong@example.com']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id, 'input' => 'right@example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_request');

        $this->assertNull(ResendAction::$received);
    }

    public function test_an_action_that_takes_no_input_ignores_what_is_sent_along(): void
    {
        $invoice = $this->pendingInvoice(['qpay_invoice_id' => 'settled-1']);

        $this->signedPost('/_hub/v1/actions/check_payment', ['id' => (string) $invoice->id, 'input' => ['status' => 'PENDING']])
            ->assertOk()
            ->assertJsonPath('outcome', 'paid');

        $this->assertSame('PAID', $invoice->refresh()->status);
    }

    public function test_an_action_the_site_switched_off_cannot_be_run_and_is_not_offered(): void
    {
        config(['hub.testing.resend_enabled' => false]);
        $invoice = $this->paidInvoice(['email' => 'wrong@example.com']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id, 'input' => ['email' => 'right@example.com']])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'unknown_action');

        $this->assertSame('wrong@example.com', $invoice->refresh()->email);
        $this->signedGet('/_hub/v1/manifest')->assertOk()->assertJsonPath('actions', [
            ['name' => 'check_payment', 'stream' => 'orders', 'description' => 'Ask the provider whether the invoice was paid', 'input' => [], 'daily_limit' => null],
        ]);
    }

    public function test_check_command_names_the_actions_that_are_switched_off(): void
    {
        config(['hub.testing.resend_enabled' => false]);

        Artisan::call('hub:check');
        $this->assertStringContainsString('enabled: check_payment; switched off: resend', Artisan::output());

        config(['hub.testing.resend_enabled' => true]);

        Artisan::call('hub:check');
        $this->assertStringContainsString('enabled: check_payment, resend', Artisan::output());
    }

    public function test_manifest_tells_the_hub_what_input_an_action_takes_and_how_many_rows_it_may_change(): void
    {
        config(['hub.testing.resend_daily_limit' => 5]);

        $this->signedGet('/_hub/v1/manifest')
            ->assertOk()
            ->assertJsonPath('actions.1', [
                'name' => 'resend',
                'stream' => 'orders',
                'description' => null,
                'input' => ['email', 'note'],
                'daily_limit' => 5,
            ]);
    }

    public function test_an_action_stops_at_its_daily_limit_and_works_again_a_day_later(): void
    {
        config(['hub.testing.resend_daily_limit' => 2]);
        $first = $this->paidInvoice(['email' => 'a@example.com']);
        $second = $this->paidInvoice(['email' => 'b@example.com']);
        $third = $this->paidInvoice(['email' => 'c@example.com']);

        $this->signedPost(self::PATH, ['id' => (string) $first->id, 'input' => ['email' => 'new-a@example.com']])->assertOk();
        // A call that changes nothing does not use up the limit.
        $this->signedPost(self::PATH, ['id' => (string) $first->id, 'input' => ['email' => 'new-a@example.com']])
            ->assertOk()
            ->assertJsonPath('outcome', 'already_sent');
        $this->signedPost(self::PATH, ['id' => (string) $second->id, 'input' => ['email' => 'new-b@example.com']])->assertOk();

        $this->signedPost(self::PATH, ['id' => (string) $third->id, 'input' => ['email' => 'new-c@example.com']])
            ->assertTooManyRequests()
            ->assertJsonPath('error.code', 'limit_reached');
        $this->assertSame('c@example.com', $third->refresh()->email);

        $this->travel(24)->hours();
        $this->travel(1)->seconds();

        $this->signedPost(self::PATH, ['id' => (string) $third->id, 'input' => ['email' => 'new-c@example.com']])->assertOk();
        $this->assertSame('new-c@example.com', $third->refresh()->email);
    }

    public function test_a_daily_limit_of_zero_lets_nothing_through(): void
    {
        config(['hub.testing.resend_daily_limit' => 0]);
        $invoice = $this->paidInvoice(['email' => 'wrong@example.com']);

        $this->signedPost(self::PATH, ['id' => (string) $invoice->id, 'input' => ['email' => 'right@example.com']])
            ->assertTooManyRequests()
            ->assertJsonPath('error.code', 'limit_reached');

        $this->assertSame('wrong@example.com', $invoice->refresh()->email);
    }
}
