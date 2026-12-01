<?php

namespace Chinkhuu\HubConnector\Http\Controllers;

use Chinkhuu\HubConnector\Http\HubResponse;
use Chinkhuu\HubConnector\HubConnector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ActionController
{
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
        $input = json_decode((string) $request->getContent(), true);

        $validator = Validator::make(is_array($input) ? $input : [], [
            'id' => ['required', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return HubResponse::error('invalid_request', $validator->errors()->first(), 422);
        }

        $id = (string) $validator->validated()['id'];

        try {
            $result = $definition->handle($id);
        } catch (Throwable $exception) {
            report($exception);

            return HubResponse::error('action_failed', 'The site could not complete the action.', 500);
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
}
