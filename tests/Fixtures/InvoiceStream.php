<?php

namespace Chinkhuu\HubConnector\Tests\Fixtures;

use Chinkhuu\HubConnector\Stream;
use Chinkhuu\HubConnector\Transaction;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class InvoiceStream extends Stream
{
    public function name(): string
    {
        return 'invoices';
    }

    public function description(): ?string
    {
        return 'Paid invoices';
    }

    public function query(): EloquentBuilder|QueryBuilder
    {
        return Invoice::query()
            ->select(['id', 'amount', 'status', 'qpay_invoice_id', 'variant', 'paid_at', 'created_at', 'updated_at'])
            ->where('status', 'PAID');
    }

    public function occurredAt(): string|Expression
    {
        return DB::raw('COALESCE(invoices.paid_at, invoices.updated_at)');
    }

    public function cursorColumn(): string
    {
        return 'invoices.updated_at';
    }

    public function keyColumn(): string
    {
        return 'invoices.id';
    }

    public function map(object $row): Transaction
    {
        return new Transaction(
            product: 'report',
            provider: 'qpay',
            providerRef: $row->qpay_invoice_id,
            createdAt: $row->created_at,
            attributes: ['variant' => $row->variant],
        );
    }
}
