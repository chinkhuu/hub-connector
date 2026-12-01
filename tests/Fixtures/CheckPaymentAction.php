<?php

namespace Chinkhuu\HubConnector\Tests\Fixtures;

use Chinkhuu\HubConnector\Action;
use Chinkhuu\HubConnector\ActionResult;
use Illuminate\Support\Carbon;

/**
 * Stands in for a provider lookup: an invoice whose provider id starts with "settled" has been paid.
 */
class CheckPaymentAction extends Action
{
    public function name(): string
    {
        return 'check_payment';
    }

    public function stream(): string
    {
        return 'orders';
    }

    public function description(): ?string
    {
        return 'Ask the provider whether the invoice was paid';
    }

    public function handle(string $id): ActionResult
    {
        $invoice = Invoice::query()->find($id);

        if ($invoice === null) {
            return new ActionResult('not_found');
        }

        if ($invoice->status === 'PAID') {
            return new ActionResult('already_paid');
        }

        if (! str_starts_with((string) $invoice->qpay_invoice_id, 'settled')) {
            return new ActionResult('unpaid', message: 'The provider has no payment for this invoice.');
        }

        $invoice->update(['status' => 'PAID', 'paid_at' => Carbon::now()]);

        return new ActionResult('paid', changed: true);
    }
}
