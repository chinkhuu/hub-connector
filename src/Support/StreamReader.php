<?php

namespace Chinkhuu\HubConnector\Support;

use Chinkhuu\HubConnector\Stream;
use Chinkhuu\HubConnector\Transaction;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;

/**
 * Runs the reads the hub needs against one stream.
 */
final class StreamReader
{
    public function __construct(
        private readonly Stream $stream,
        private readonly string $timezone,
        private readonly string $currency,
    ) {}

    /**
     * Rows changed after the cursor, oldest change first.
     *
     * Rows changed after the cutoff are held back so that a transaction which
     * is still committing cannot slip behind the cursor and be missed.
     */
    public function changedSince(?Cursor $cursor, int $limit, DateTimeInterface $cutoff): Page
    {
        $cursorColumn = $this->stream->cursorColumn();
        $keyColumn = $this->stream->keyColumn();

        $query = $this->rows()
            ->where($cursorColumn, '<=', $cutoff->format('Y-m-d H:i:s'))
            ->orderBy($cursorColumn)
            ->orderBy($keyColumn);

        if ($cursor !== null) {
            $query
                ->where($cursorColumn, '>=', $cursor->position)
                ->where(function ($query) use ($cursor, $cursorColumn, $keyColumn): void {
                    $query
                        ->where($cursorColumn, '>', $cursor->position)
                        ->orWhere($keyColumn, '>', $cursor->key);
                });
        }

        return $this->page(
            $query,
            $limit,
            fn (object $row): Cursor => new Cursor($this->key($row), (string) $row->hub_cursor),
            $cursor,
        );
    }

    /**
     * Every row that occurred within the given site-local dates, ordered by key.
     *
     * Used to re-read a day whose summary did not match, including finding
     * rows that were deleted on the site.
     */
    public function occurredBetween(string $from, string $to, ?Cursor $cursor, int $limit): Page
    {
        $keyColumn = $this->stream->keyColumn();

        $query = $this->withinDates($this->rows(), $from, $to)->orderBy($keyColumn);

        if ($cursor !== null) {
            $query->where($keyColumn, '>', $cursor->key);
        }

        return $this->page(
            $query,
            $limit,
            fn (object $row): Cursor => new Cursor($this->key($row)),
            $cursor,
        );
    }

    /**
     * The row with the given key as the hub would receive it, or null when the stream has no such row.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        $row = $this->rows()->where($this->stream->keyColumn(), $id)->first();

        return $row === null ? null : $this->present($row);
    }

    /**
     * Row count and amount per site-local date, with the paid part on its own.
     *
     * @return array<int, array{date: string, count: int, amount: int, paid_count: int, paid_amount: int}>
     */
    public function summary(string $from, string $to): array
    {
        $query = $this->base();
        $date = 'DATE('.$this->sql($query, $this->stream->occurredAt()).')';

        return $this->withinDates($query, $from, $to)
            ->select([new Expression("{$date} as hub_date"), ...$this->aggregates($query)])
            ->groupByRaw($date)
            ->orderByRaw($date)
            ->get()
            ->map(fn (object $row): array => ['date' => (string) $row->hub_date] + $this->counts($row))
            ->all();
    }

    /**
     * Row count and amount of the whole stream, with the paid part on its own.
     *
     * @return array{count: int, amount: int, paid_count: int, paid_amount: int}
     */
    public function totals(): array
    {
        $query = $this->base();

        return $this->counts($query->select($this->aggregates($query))->first());
    }

    /**
     * The count and amount columns of an aggregate. Without a paid condition every row counts as paid.
     *
     * @return array<int, Expression>
     */
    private function aggregates(QueryBuilder $query): array
    {
        $amount = $this->sql($query, $this->stream->amount());
        $paid = $this->stream->paidWhen();
        $paidSql = $paid === null ? null : (string) $paid->getValue($query->getGrammar());

        return [
            new Expression('COUNT(*) as hub_count'),
            new Expression("SUM({$amount}) as hub_amount"),
            new Expression($paidSql === null
                ? 'COUNT(*) as hub_paid_count'
                : "SUM(CASE WHEN {$paidSql} THEN 1 ELSE 0 END) as hub_paid_count"),
            new Expression($paidSql === null
                ? "SUM({$amount}) as hub_paid_amount"
                : "SUM(CASE WHEN {$paidSql} THEN {$amount} ELSE 0 END) as hub_paid_amount"),
        ];
    }

    /**
     * @return array{count: int, amount: int, paid_count: int, paid_amount: int}
     */
    private function counts(?object $row): array
    {
        return [
            'count' => (int) ($row->hub_count ?? 0),
            'amount' => Normalizer::amount($row->hub_amount ?? 0),
            'paid_count' => (int) ($row->hub_paid_count ?? 0),
            'paid_amount' => Normalizer::amount($row->hub_paid_amount ?? 0),
        ];
    }

    /**
     * The stream's query, selecting the connector's own columns next to the adapter's.
     */
    private function rows(): EloquentBuilder|QueryBuilder
    {
        $query = $this->stream->query();
        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;

        if ($base->columns === null) {
            $query->select($this->defaultColumns($query, $base));
        }

        $query->reorder();

        return $query->selectRaw(sprintf(
            '%s as hub_key, %s as hub_cursor, %s as hub_occurred_at, %s as hub_amount',
            $this->sql($base, $this->stream->keyColumn()),
            $this->sql($base, $this->stream->cursorColumn()),
            $this->sql($base, $this->stream->occurredAt()),
            $this->sql($base, $this->stream->amount()),
        ));
    }

    /**
     * The stream's query without selects, eager loads or ordering, for aggregates.
     */
    private function base(): QueryBuilder
    {
        $query = $this->stream->query();

        return ($query instanceof EloquentBuilder ? $query->toBase() : $query)->reorder();
    }

    private function defaultColumns(EloquentBuilder|QueryBuilder $query, QueryBuilder $base): string
    {
        if ($query instanceof EloquentBuilder) {
            return $query->getModel()->getTable().'.*';
        }

        return is_string($base->from) && ! str_contains(strtolower($base->from), ' as ')
            ? $base->from.'.*'
            : '*';
    }

    private function withinDates(EloquentBuilder|QueryBuilder $query, string $from, string $to): EloquentBuilder|QueryBuilder
    {
        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        $occurred = $this->sql($base, $this->stream->occurredAt());

        // Date-only bounds compare correctly against both DATE and DATETIME columns on every driver.
        return $query->whereRaw("{$occurred} >= ? and {$occurred} < ?", [
            $from,
            Carbon::parse($to)->addDay()->toDateString(),
        ]);
    }

    /**
     * @param  Closure(object): Cursor  $cursorFor
     */
    private function page(EloquentBuilder|QueryBuilder $query, int $limit, Closure $cursorFor, ?Cursor $current): Page
    {
        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit)->values();
        $last = $rows->last();

        return new Page(
            rows: $rows->map(fn (object $row): array => $this->present($row))->all(),
            nextCursor: $last !== null ? $cursorFor($last)->encode() : $current?->encode(),
            hasMore: $hasMore,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(object $row): array
    {
        $transaction = $this->stream->map($row);

        return [
            'id' => (string) $row->hub_key,
            'kind' => $this->stream->kind(),
            'status' => $transaction->status,
            'amount' => Normalizer::amount($row->hub_amount),
            'currency' => $transaction->currency ?? $this->currency,
            'occurred_at' => Normalizer::utc($row->hub_occurred_at, $this->timezone),
            'created_at' => Normalizer::utc($transaction->createdAt, $this->timezone),
            'updated_at' => Normalizer::utc($row->hub_cursor, $this->timezone),
            'product' => $transaction->product,
            'provider' => $transaction->provider,
            'provider_ref' => $transaction->providerRef,
            'customer' => $this->customer($transaction),
            'attributes' => (object) $transaction->attributes,
        ];
    }

    /**
     * @return array{email: string|null, phone: string|null}|null
     */
    private function customer(Transaction $transaction): ?array
    {
        $email = trim((string) $transaction->customerEmail);
        $phone = trim((string) $transaction->customerPhone);

        if ($email === '' && $phone === '') {
            return null;
        }

        return [
            'email' => $email === '' ? null : $email,
            'phone' => $phone === '' ? null : $phone,
        ];
    }

    private function key(object $row): int|string
    {
        return is_int($row->hub_key) ? $row->hub_key : (string) $row->hub_key;
    }

    private function sql(QueryBuilder $query, string|ExpressionContract $column): string
    {
        $grammar = $query->getGrammar();

        return $column instanceof ExpressionContract
            ? (string) $column->getValue($grammar)
            : $grammar->wrap($column);
    }
}
