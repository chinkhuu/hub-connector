<?php

namespace Chinkhuu\HubConnector\Tests\Fixtures;

use Chinkhuu\HubConnector\Stream;
use Chinkhuu\HubConnector\Transaction;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class ExpenseStream extends Stream
{
    public function name(): string
    {
        return 'expenses';
    }

    public function kind(): string
    {
        return 'expense';
    }

    public function query(): EloquentBuilder|QueryBuilder
    {
        return DB::table('expenses');
    }

    public function occurredAt(): string|Expression
    {
        return 'date';
    }

    public function map(object $row): Transaction
    {
        return new Transaction(
            status: 'recorded',
            createdAt: $row->created_at,
            attributes: ['category' => $row->category],
        );
    }
}
