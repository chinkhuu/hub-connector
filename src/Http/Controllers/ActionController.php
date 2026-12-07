<?php

namespace Chinkhuu\HubConnector\Http\Controllers;

use Chinkhuu\HubConnector\Action;
use Chinkhuu\HubConnector\Contracts\AcceptsInput;
use Chinkhuu\HubConnector\Http\HubResponse;
use Chinkhuu\HubConnector\HubConnector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ActionController
{
    /**
     * How long a change counts towards an action's daily limit.
     */
    private const LIMIT_WINDOW_SECONDS = 86400;

    public function __construct(protected HubConnector $hub) {}

    /**
     * Run one of the site's actions on a single row and report what it did,
     * together with the row as it is afterwards.
     */
    public function __invoke(Request $request, string $action): JsonResponse
    {
        $definition = $this->hub->action($action);

        if ($definition === null) {
            return HubResponse::error('unknown_action', "Action [{$action}] is not defined.", 404);
        }

        // The signed raw body is decoded here because global middleware may alter the parsed input.
        $payload = json_decode((string) $request->getContent(), true);

        $validator = Validator::make(is_array($payload) ? $payload : [], [
            'id' => ['required', 'string', 'max:64'],
            'input' => ['sometimes', 'array'],
        ]);

        if ($validator->fails()) {
            return HubResponse::error('invalid_request', $validator->errors()->first(), 422);
        }

        $id = (string) $validator->validated()['id'];
        $input = [];

        if ($definition instanceof AcceptsInput) {
            $inputValidator = Validator::make((array) ($validator->validated()['input'] ?? []), $definition->rules());

            if ($inputValidator->fails()) {
                return HubResponse::error('invalid_input', $inputValidator->errors()->first(), 422);
            }

            $input = $inputValidator->validated();
        }

        if ($this->limitReached($definition)) {
            return HubResponse::error('limit_reached', "Action [{$action}] has reached the number of rows it may change in 24 hours.", 429);
        }

        try {
            $result = $definition instanceof AcceptsInput
                ? $definition->handle($id, $input)
                : $definition->handle($id);
        } catch (Throwable $exception) {
            report($exception);

            return HubResponse::error('action_failed', 'The site could not complete the action.', 500);
        }

        if ($result->changed && $definition->dailyLimit() !== null) {
            RateLimiter::hit($this->limitKey($definition), self::LIMIT_WINDOW_SECONDS);
        }

        $stream = $this->hub->stream($definition->stream());

        return new JsonResponse([
            'action' => $definition->name(),
            'stream' => $definition->stream(),
            'id' => $id,
            'outcome' => $result->outcome,
            'changed' => $result->changed,
            'message' => $result->message,
            'row' => $stream === null ? null : $this->hub->reader($stream)->find($id),
            'server_time' => Carbon::now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /**
     * Whether the action has already changed as many rows as it may within 24 hours.
     */
    protected function limitReached(Action $action): bool
    {
        $limit = $action->dailyLimit();

        if ($limit === null) {
            return false;
        }

        return $limit < 1 || RateLimiter::tooManyAttempts($this->limitKey($action), $limit);
    }

    protected function limitKey(Action $action): string
    {
        return 'hub-action-changes:'.$action->name();
    }
}
