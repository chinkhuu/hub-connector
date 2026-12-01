<?php

namespace Chinkhuu\HubConnector\Tests\Fixtures;

use Chinkhuu\HubConnector\Stream;
use Chinkhuu\HubConnector\Transaction;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Every invoice whatever its status, with who it is billed to.
 */
class OrderStream extends Stream
{
    public function name(): string
    {
        return 'orders';
    }

    public function query(): EloquentBuilder|QueryBuilder
    {
        return Invoice::query()
            ->select(['id', 'amount', 'status', 'qpay_invoice_id', 'email', 'phone', 'paid_at', 'created_at', 'updated_at']);
    }

    public function occurredAt(): string|Expression
    {
        return DB::raw("CASE WHEN invoices.status = 'PAID' THEN COALESCE(invoices.paid_at, invoices.updated_at) ELSE invoices.created_at END");
    }

    public function paidWhen(): ?Expression
    {
        return DB::raw("invoices.status = 'PAID'");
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
            status: $row->status === 'PAID' ? 'paid' : 'pending',
            provider: 'qpay',
            providerRef: $row->qpay_invoice_id,
            createdAt: $row->created_at,
            customerEmail: $row->email,
            customerPhone: $row->phone,
        );
    }
}
