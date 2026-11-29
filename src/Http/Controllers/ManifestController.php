<?php

namespace Chinkhuu\HubConnector\Http\Controllers;

use Chinkhuu\HubConnector\HubConnector;
use Illuminate\Http\JsonResponse;

class ManifestController
{
    public function __invoke(HubConnector $hub): JsonResponse
    {
        return new JsonResponse($hub->manifest());
    }
}
