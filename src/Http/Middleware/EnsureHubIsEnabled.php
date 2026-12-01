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
     * Hide the hub routes entirely until the connector is fully configured,
     * and the action routes until actions have a secret of their own.
     */
    public function handle(Request $request, Closure $next, string $scope = 'read'): Response
    {
        if (! $this->hub->enabled() || ($scope === 'action' && ! $this->hub->actionsEnabled())) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
