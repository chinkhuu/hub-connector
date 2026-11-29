<?php

namespace Chinkhuu\HubConnector\Http\Middleware;

use Chinkhuu\HubConnector\HubConnector;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class EnsureHubIsEnabled
{
    public function __construct(protected HubConnector $hub) {}

    /**
     * Hide the hub routes entirely until the connector is fully configured.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->hub->enabled()) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
