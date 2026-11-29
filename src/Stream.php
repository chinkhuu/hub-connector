<?php

namespace Chinkhuu\HubConnector;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * One exportable ledger of a site, such as its paid invoices or its expenses.
 *
 * The connector reads the id, amount, occurred-at and updated-at values
 * straight from the columns declared here, so the rows it sends and the daily
 * summary it reports always come from the same SQL and cannot drift apart.
 */
abstract class Stream
{
    /**
     * Unique name of the stream: lowercase letters, digits and underscores.
     */
    abstract public function name(): string;

    /**
     * The settled rows to export, for example only paid invoices.
     *
     * Select explicit columns when the table has heavy ones (QR images, raw
     * provider payloads), and qualify columns whenever the query has joins.
     * Return a fresh builder on every call.
     */
    abstract public function query(): EloquentBuilder|QueryBuilder;

    /**
     * When the money moved, as a column or raw SQL expression.
     *
     * Must never be null for an exported row; fall back with COALESCE if the
     * natural column can be empty.
     */
    abstract public function occurredAt(): string|Expression;

    /**
     * The descriptive fields of a row. Never include personal data.
     */
    abstract public function map(object $row): Transaction;

    /**
     * What the rows mean to the hub: revenue, expense, refund, ...
     */
    public function kind(): string
    {
        return 'revenue';
    }

    public function description(): ?string
    {
        return null;
    }

    /**
     * The timestamp column that changes whenever an exported row changes.
     */
    public function cursorColumn(): string
    {
        return 'updated_at';
    }

    /**
     * The unique key column of an exported row.
     */
    public function keyColumn(): string
    {
        return 'id';
    }

    /**
     * The amount in whole currency units, as a column or raw SQL expression.
     */
    public function amount(): string|Expression
    {
        return 'amount';
    }
}
