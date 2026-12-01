<?php

namespace Chinkhuu\HubConnector\Tests\Feature;

use Chinkhuu\HubConnector\Tests\TestCase;

class StreamWindowAndSummaryTest extends TestCase
{
    public function test_summary_groups_paid_rows_by_site_local_date(): void
    {
        // 00:30 in Ulaanbaatar is still the previous day in UTC; it must count for the local day.
        $this->paidInvoice(['amount' => '9900.00', 'paid_at' => '2026-11-28 00:30:00']);
        $this->paidInvoice(['amount' => '14900.00', 'paid_at' => '2026-11-28 23:59:59']);
        $this->paidInvoice(['amount' => '9900.00', 'paid_at' => '2026-11-29 00:00:00']);
        $this->paidInvoice(['amount' => '9900.00', 'paid_at' => '2026-11-30 08:00:00']);
        $this->paidInvoice(['amount' => '9900.00', 'status' => 'PENDING', 'paid_at' => null, 'updated_at' => '2026-11-28 10:00:00']);

        $this->signedGet('/_hub/v1/streams/invoices/summary', ['from' => '2026-11-28', 'to' => '2026-11-29'])
            ->assertOk()
            ->assertExactJson([
                'stream' => 'invoices',
                'from' => '2026-11-28',
                'to' => '2026-11-29',
                'timezone' => 'Asia/Ulaanbaatar',
                'days' => [
                    ['date' => '2026-11-28', 'count' => 2, 'amount' => 24800, 'paid_count' => 2, 'paid_amount' => 24800],
                    ['date' => '2026-11-29', 'count' => 1, 'amount' => 9900, 'paid_count' => 1, 'paid_amount' => 9900],
                ],
                'total' => ['count' => 3, 'amount' => 34700, 'paid_count' => 3, 'paid_amount' => 34700],
            ]);
    }

    public function test_summary_of_a_range_without_rows_is_empty(): void
    {
        $this->paidInvoice(['paid_at' => '2026-11-28 10:00:00']);

        $this->signedGet('/_hub/v1/streams/invoices/summary', ['from' => '2026-10-01', 'to' => '2026-10-31'])
            ->assertOk()
            ->assertJsonPath('days', [])
            ->assertJsonPath('total', ['count' => 0, 'amount' => 0, 'paid_count' => 0, 'paid_amount' => 0]);
    }

    public function test_summary_works_for_a_stream_dated_by_a_date_column(): void
    {
        $this->expense(['amount' => '50000.00', 'date' => '2026-11-28']);
        $this->expense(['amount' => '25000.00', 'date' => '2026-11-28']);
        $this->expense(['amount' => '10000.00', 'date' => '2026-11-29']);

        $this->signedGet('/_hub/v1/streams/expenses/summary', ['from' => '2026-11-28', 'to' => '2026-11-28'])
            ->assertOk()
            ->assertJsonPath('days', [['date' => '2026-11-28', 'count' => 2, 'amount' => 75000, 'paid_count' => 2, 'paid_amount' => 75000]]);
    }

    public function test_summary_requires_an_ordered_date_range(): void
    {
        $this->signedGet('/_hub/v1/streams/invoices/summary')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_request');

        $this->signedGet('/_hub/v1/streams/invoices/summary', ['from' => '2026-11-29', 'to' => '2026-11-28'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_request');

        $this->signedGet('/_hub/v1/streams/invoices/summary', ['from' => '29/11/2026', 'to' => '30/11/2026'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_request');
    }

    public function test_a_window_lists_every_row_of_the_dates_in_key_order_page_by_page(): void
    {
        $before = $this->paidInvoice(['paid_at' => '2026-11-27 23:59:59']);
        $first = $this->paidInvoice(['paid_at' => '2026-11-28 00:00:00']);
        $second = $this->paidInvoice(['paid_at' => '2026-11-29 12:00:00']);
        $third = $this->paidInvoice(['paid_at' => '2026-11-29 23:59:59']);
        $after = $this->paidInvoice(['paid_at' => '2026-11-30 00:00:00']);
        $window = ['from' => '2026-11-28', 'to' => '2026-11-29', 'limit' => '2'];

        $pageOne = $this->signedGet('/_hub/v1/streams/invoices', $window)->assertOk();
        $pageTwo = $this->signedGet('/_hub/v1/streams/invoices', $window + ['cursor' => $pageOne->json('next_cursor')])->assertOk();

        $pageOne->assertJsonPath('mode', 'window');
        $this->assertSame([(string) $first->id, (string) $second->id], $pageOne->json('data.*.id'));
        $this->assertTrue($pageOne->json('has_more'));
        $this->assertSame([(string) $third->id], $pageTwo->json('data.*.id'));
        $this->assertFalse($pageTwo->json('has_more'));
        $this->assertNotContains((string) $before->id, $pageOne->json('data.*.id'));
        $this->assertNotContains((string) $after->id, $pageTwo->json('data.*.id'));
    }

    public function test_a_window_and_its_summary_describe_the_same_rows(): void
    {
        $this->paidInvoice(['amount' => '9900.00', 'paid_at' => '2026-11-28 00:30:00']);
        $this->paidInvoice(['amount' => '14900.00', 'paid_at' => '2026-11-28 18:00:00']);
        $this->paidInvoice(['amount' => '4900.00', 'paid_at' => null, 'updated_at' => '2026-11-28 20:00:00']);
        $this->paidInvoice(['amount' => '9900.00', 'paid_at' => '2026-11-29 09:00:00']);
        $range = ['from' => '2026-11-28', 'to' => '2026-11-28'];

        $rows = $this->signedGet('/_hub/v1/streams/invoices', $range)->assertOk()->json('data');
        $summary = $this->signedGet('/_hub/v1/streams/invoices/summary', $range)->assertOk()->json('total');

        $this->assertSame(['count' => 3, 'amount' => 29700, 'paid_count' => 3, 'paid_amount' => 29700], $summary);
        $this->assertCount($summary['count'], $rows);
        $this->assertSame($summary['amount'], array_sum(array_column($rows, 'amount')));
    }

    public function test_a_window_needs_both_dates(): void
    {
        $this->signedGet('/_hub/v1/streams/invoices', ['from' => '2026-11-28'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_request');
    }

    public function test_a_change_cursor_is_refused_in_a_window(): void
    {
        $changeCursor = rtrim(strtr(base64_encode(json_encode(['k' => 5, 't' => '2026-11-28 10:00:00'])), '+/', '-_'), '=');

        $this->signedGet('/_hub/v1/streams/invoices', ['from' => '2026-11-28', 'to' => '2026-11-28', 'cursor' => $changeCursor])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_cursor');
    }
}
