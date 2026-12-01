<?php

namespace Chinkhuu\HubConnector\Http\Controllers;

use Chinkhuu\HubConnector\Http\HubResponse;
use Chinkhuu\HubConnector\HubConnector;
use Chinkhuu\HubConnector\Support\Cursor;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class StreamController
{
    public function __construct(
        protected HubConnector $hub,
        protected Config $config,
    ) {}

    /**
     * List rows of a stream.
     *
     * Without dates it returns the rows changed since the cursor. With "from"
     * and "to" it returns every row that occurred within those site-local dates.
     */
    public function index(Request $request, string $stream): JsonResponse
    {
        $definition = $this->hub->stream($stream);

        if ($definition === null) {
            return HubResponse::error('unknown_stream', "Stream [{$stream}] is not defined.", 404);
        }

        $maximum = max(1, (int) $this->config->get('hub.page_size.max', 1000));

        $validator = Validator::make($request->query(), [
            'cursor' => ['nullable', 'string', 'max:512'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.$maximum],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if ($validator->fails()) {
            return HubResponse::error('invalid_request', $validator->errors()->first(), 422);
        }

        $input = $validator->validated();
        $isWindow = isset($input['from'], $input['to']);
        $limit = (int) ($input['limit'] ?? min($maximum, (int) $this->config->get('hub.page_size.default', 500)));
        $cursor = null;

        if (isset($input['cursor'])) {
            $cursor = Cursor::decode($input['cursor']);

            if ($cursor === null || ($cursor->position === null) !== $isWindow) {
                return HubResponse::error('invalid_cursor', 'The cursor does not belong to this kind of request.', 422);
            }
        }

        $reader = $this->hub->reader($definition);

        $page = $isWindow
            ? $reader->occurredBetween($input['from'], $input['to'], $cursor, $limit)
            : $reader->changedSince($cursor, $limit, Carbon::now()->subSeconds(max(0, (int) $this->config->get('hub.cursor_lag', 10))));

        return new JsonResponse([
            'stream' => $definition->name(),
            'mode' => $isWindow ? 'window' : 'changes',
            'data' => $page->rows,
            'next_cursor' => $page->nextCursor,
            'has_more' => $page->hasMore,
            'server_time' => Carbon::now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /**
     * Row count and amount per site-local date, with the paid part on its own, for reconciling the hub's copy.
     */
    public function summary(Request $request, string $stream): JsonResponse
    {
        $definition = $this->hub->stream($stream);

        if ($definition === null) {
            return HubResponse::error('unknown_stream', "Stream [{$stream}] is not defined.", 404);
        }

        $validator = Validator::make($request->query(), [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if ($validator->fails()) {
            return HubResponse::error('invalid_request', $validator->errors()->first(), 422);
        }

        $input = $validator->validated();
        $days = $this->hub->reader($definition)->summary($input['from'], $input['to']);

        return new JsonResponse([
            'stream' => $definition->name(),
            'from' => $input['from'],
            'to' => $input['to'],
            'timezone' => $this->hub->timezone(),
            'days' => $days,
            'total' => [
                'count' => array_sum(array_column($days, 'count')),
                'amount' => array_sum(array_column($days, 'amount')),
                'paid_count' => array_sum(array_column($days, 'paid_count')),
                'paid_amount' => array_sum(array_column($days, 'paid_amount')),
            ],
        ]);
    }
}
