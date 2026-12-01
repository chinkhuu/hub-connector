<?php

namespace Chinkhuu\HubConnector\Tests\Feature;

use Chinkhuu\HubConnector\Tests\Fixtures\Invoice;
use Chinkhuu\HubConnector\Tests\TestCase;
use Illuminate\Support\Carbon;

class StreamChangesTest extends TestCase
{
    public function test_a_paid_invoice_is_exported_in_the_standard_shape(): void
    {
        $invoice = $this->paidInvoice([
            'amount' => '9900.00',
            'qpay_invoice_id' => 'qpay-123',
            'variant' => 'urgency',
            'qr_image' => str_repeat('x', 1000),
            'paid_at' => '2026-11-29 11:30:00',
            'created_at' => '2026-11-29 11:00:00',
            'updated_at' => '2026-11-29 11:30:05',
        ]);

        $this->signedGet('/_hub/v1/streams/invoices')
            ->assertOk()
            ->assertExactJson([
                'stream' => 'invoices',
                'mode' => 'changes',
                'data' => [[
                    'id' => (string) $invoice->id,
                    'kind' => 'revenue',
                    'status' => 'paid',
                    'amount' => 9900,
                    'currency' => 'MNT',
                    'occurred_at' => '2026-11-29T03:30:00Z',
                    'created_at' => '2026-11-29T03:00:00Z',
                    'updated_at' => '2026-11-29T03:30:05Z',
                    'product' => 'report',
                    'provider' => 'qpay',
                    'provider_ref' => 'qpay-123',
                    'customer' => null,
                    'attributes' => ['variant' => 'urgency'],
                ]],
                'next_cursor' => $this->cursor($invoice->id, '2026-11-29 11:30:05'),
                'has_more' => false,
                'server_time' => '2026-11-29T04:00:00Z',
            ]);
    }

    public function test_rows_outside_the_stream_query_are_not_exported(): void
    {
        $paid = $this->paidInvoice();
        $this->paidInvoice(['status' => 'PENDING', 'paid_at' => null]);

        $this->signedGet('/_hub/v1/streams/invoices')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (string) $paid->id);
    }

    public function test_occurred_at_falls_back_through_the_stream_expression(): void
    {
        $this->paidInvoice(['paid_at' => null, 'updated_at' => '2026-11-29 10:00:00']);

        $this->signedGet('/_hub/v1/streams/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.occurred_at', '2026-11-29T02:00:00Z');
    }

    public function test_pages_follow_change_order_without_skipping_or_repeating_rows_that_changed_in_the_same_second(): void
    {
        $sameSecond = '2026-11-29 10:00:00';
        $first = $this->paidInvoice(['updated_at' => $sameSecond]);
        $second = $this->paidInvoice(['updated_at' => $sameSecond]);
        $third = $this->paidInvoice(['updated_at' => $sameSecond]);
        $later = $this->paidInvoice(['updated_at' => '2026-11-29 10:00:01']);
        $earlier = $this->paidInvoice(['updated_at' => '2026-11-29 09:00:00']);

        $pageOne = $this->signedGet('/_hub/v1/streams/invoices', ['limit' => '2'])->assertOk();
        $pageTwo = $this->signedGet('/_hub/v1/streams/invoices', ['limit' => '2', 'cursor' => $pageOne->json('next_cursor')])->assertOk();
        $pageThree = $this->signedGet('/_hub/v1/streams/invoices', ['limit' => '2', 'cursor' => $pageTwo->json('next_cursor')])->assertOk();

        $this->assertSame([(string) $earlier->id, (string) $first->id], $pageOne->json('data.*.id'));
        $this->assertTrue($pageOne->json('has_more'));
        $this->assertSame([(string) $second->id, (string) $third->id], $pageTwo->json('data.*.id'));
        $this->assertTrue($pageTwo->json('has_more'));
        $this->assertSame([(string) $later->id], $pageThree->json('data.*.id'));
        $this->assertFalse($pageThree->json('has_more'));
    }

    public function test_an_exhausted_cursor_returns_nothing_and_stays_put(): void
    {
        $invoice = $this->paidInvoice(['updated_at' => '2026-11-29 10:00:00']);
        $cursor = $this->cursor($invoice->id, '2026-11-29 10:00:00');

        $this->signedGet('/_hub/v1/streams/invoices', ['cursor' => $cursor])
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('next_cursor', $cursor)
            ->assertJsonPath('has_more', false);
    }

    public function test_a_row_changed_after_it_was_read_is_sent_again(): void
    {
        $changed = $this->paidInvoice(['updated_at' => '2026-11-29 10:00:00']);
        $untouched = $this->paidInvoice(['updated_at' => '2026-11-29 10:00:00']);
        $cursor = $this->cursor($untouched->id, '2026-11-29 10:00:00');

        Invoice::query()->whereKey($changed->id)->update(['amount' => '14900.00', 'updated_at' => '2026-11-29 10:05:00']);

        $this->signedGet('/_hub/v1/streams/invoices', ['cursor' => $cursor])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (string) $changed->id)
            ->assertJsonPath('data.0.amount', 14900);
    }

    public function test_rows_changed_within_the_lag_are_held_back_until_it_passes(): void
    {
        config(['hub.cursor_lag' => 10]);

        $this->paidInvoice(['updated_at' => Carbon::now()->subSeconds(5)]);

        $this->signedGet('/_hub/v1/streams/invoices')->assertOk()->assertJsonCount(0, 'data');

        $this->travel(6)->seconds();

        $this->signedGet('/_hub/v1/streams/invoices')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_query_builder_stream_with_a_date_column_is_exported(): void
    {
        $id = $this->expense(['amount' => '50000.00', 'date' => '2026-11-28', 'category' => 'ads']);

        $this->signedGet('/_hub/v1/streams/expenses')
            ->assertOk()
            ->assertExactJson([
                'stream' => 'expenses',
                'mode' => 'changes',
                'data' => [[
                    'id' => (string) $id,
                    'kind' => 'expense',
                    'status' => 'recorded',
                    'amount' => 50000,
                    'currency' => 'MNT',
                    'occurred_at' => '2026-11-27T16:00:00Z',
                    'created_at' => '2026-11-28T01:00:00Z',
                    'updated_at' => '2026-11-28T01:00:00Z',
                    'product' => null,
                    'provider' => null,
                    'provider_ref' => null,
                    'customer' => null,
                    'attributes' => ['category' => 'ads'],
                ]],
                'next_cursor' => $this->cursor($id, '2026-11-28 09:00:00'),
                'has_more' => false,
                'server_time' => '2026-11-29T04:00:00Z',
            ]);
    }

    public function test_an_unknown_stream_is_not_found(): void
    {
        $this->signedGet('/_hub/v1/streams/orders')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'unknown_stream');
    }

    public function test_a_page_larger_than_the_maximum_is_refused(): void
    {
        $this->signedGet('/_hub/v1/streams/invoices', ['limit' => '1001'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_request');
    }

    public function test_a_malformed_cursor_is_refused(): void
    {
        $this->signedGet('/_hub/v1/streams/invoices', ['cursor' => 'not-a-cursor'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_cursor');
    }

    public function test_a_window_cursor_is_refused_when_reading_changes(): void
    {
        $windowCursor = rtrim(strtr(base64_encode(json_encode(['k' => 5])), '+/', '-_'), '=');

        $this->signedGet('/_hub/v1/streams/invoices', ['cursor' => $windowCursor])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_cursor');
    }

    private function cursor(int $key, string $position): string
    {
        return rtrim(strtr(base64_encode(json_encode(['k' => $key, 't' => $position])), '+/', '-_'), '=');
    }
}
