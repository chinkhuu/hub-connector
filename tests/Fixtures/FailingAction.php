<?php

namespace Chinkhuu\HubConnector\Tests\Fixtures;

use Chinkhuu\HubConnector\Action;
use Chinkhuu\HubConnector\ActionResult;
use RuntimeException;

class FailingAction extends Action
{
    public function name(): string
    {
        return 'explode';
    }

    public function stream(): string
    {
        return 'orders';
    }

    public function handle(string $id): ActionResult
    {
        throw new RuntimeException('database password is hunter2');
    }
}
