<?php

namespace Chinkhuu\HubConnector\Http\Controllers;

use Chinkhuu\HubConnector\HubConnector;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class HealthController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'ok' => true,
            'version' => HubConnector::VERSION,
            'server_time' => Carbon::now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);
    }
}
