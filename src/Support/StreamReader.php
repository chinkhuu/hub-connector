<?php

namespace Chinkhuu\HubConnector\Support;

use Chinkhuu\HubConnector\Stream;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;

/**
 * Runs the three kinds of read the hub needs against one stream.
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
     * Row count and amount per site-local date.
     *
     * @return array<int, array{date: string, count: int, amount: int}>
     */
    public function summary(string $from, string $to): array
    {
        $query = $this->base();
        $date = 'DATE('.$this->sql($query, $this->stream->occurredAt()).')';
        $amount = $this->sql($query, $this->stream->amount());

        return $this->withinDates($query, $from, $to)
            ->select([
                new Expression("{$date} as hub_date"),
                new Expression('COUNT(*) as hub_count'),
                new Expression("SUM({$amount}) as hub_amount"),
            ])
            ->groupByRaw($date)
            ->orderByRaw($date)
            ->get()
            ->map(fn (object $row): array => [
                'date' => (string) $row->hub_date,
                'count' => (int) $row->hub_count,
                'amount' => Normalizer::amount($row->hub_amount),
            ])
            ->all();
    }

    /**
     * Row count and amount of the whole stream.
     *
     * @return array{count: int, amount: int}
     */
    public function totals(): array
    {
        $query = $this->base();
        $amount = $this->sql($query, $this->stream->amount());

        $row = $query
            ->select([
                new Expression('COUNT(*) as hub_count'),
                new Expression("SUM({$amount}) as hub_amount"),
            ])
            ->first();

        return [
            'count' => (int) ($row->hub_count ?? 0),
            'amount' => Normalizer::amount($row->hub_amount ?? 0),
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
            'attributes' => (object) $transaction->attributes,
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
