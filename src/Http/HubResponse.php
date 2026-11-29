<?php

namespace Chinkhuu\HubConnector\Http;

use Illuminate\Http\JsonResponse;

final class HubResponse
{
    public static function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status);
    }
}
