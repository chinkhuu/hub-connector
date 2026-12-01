<?php

namespace Chinkhuu\HubConnector\Tests\Feature;

use Chinkhuu\HubConnector\Tests\Fixtures\ActionAdapter;
use Chinkhuu\HubConnector\Tests\TestCase;

class MixedStatusStreamTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('hub.adapter', ActionAdapter::class);
    }

    public function test_an_unpaid_row_is_exported_with_its_status_and_who_it_is_billed_to(): void
    {
        $this->pendingInvoice([
            'email' => ' bat@example.com ',
            'phone' => '99112233',
            'created_at' => '2026-11-29 10:00:00',
            'updated_at' => '2026-11-29 10:05:00',
        ]);

        $this->signedGet('/_hub/v1/streams/orders')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.occurred_at', '2026-11-29T02:00:00Z')
            ->assertJsonPath('data.0.customer', ['email' => 'bat@example.com', 'phone' => '99112233']);
    }

    public function test_a_row_with_only_a_phone_number_has_no_email(): void
    {
        $this->pendingInvoice(['email' => '', 'phone' => '99112233']);

        $this->signedGet('/_hub/v1/streams/orders')
            ->assertOk()
            ->assertJsonPath('data.0.customer', ['email' => null, 'phone' => '99112233']);
    }

    public function test_summary_reports_the_paid_part_of_a_day_on_its_own(): void
    {
        $this->paidInvoice(['amount' => '9900.00', 'paid_at' => '2026-11-28 09:00:00']);
        $this->paidInvoice(['amount' => '14900.00', 'paid_at' => '2026-11-28 18:00:00']);
        $this->pendingInvoice(['amount' => '9900.00', 'created_at' => '2026-11-28 12:00:00']);
        $this->pendingInvoice(['amount' => '4900.00', 'created_at' => '2026-11-29 08:00:00']);

        $this->signedGet('/_hub/v1/streams/orders/summary', ['from' => '2026-11-28', 'to' => '2026-11-29'])
            ->assertOk()
            ->assertJsonPath('days', [
                ['date' => '2026-11-28', 'count' => 3, 'amount' => 34700, 'paid_count' => 2, 'paid_amount' => 24800],
                ['date' => '2026-11-29', 'count' => 1, 'amount' => 4900, 'paid_count' => 0, 'paid_amount' => 0],
            ])
            ->assertJsonPath('total', ['count' => 4, 'amount' => 39600, 'paid_count' => 2, 'paid_amount' => 24800]);
    }
}
