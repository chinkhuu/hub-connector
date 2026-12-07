<?php

namespace Chinkhuu\HubConnector\Tests\Fixtures;

use Chinkhuu\HubConnector\Contracts\HasActions;
use Chinkhuu\HubConnector\Contracts\HubAdapter;

class InputActionAdapter implements HasActions, HubAdapter
{
    public function streams(): array
    {
        return [new OrderStream];
    }

    public function actions(): array
    {
        return [
            new CheckPaymentAction,
            new ResendAction,
        ];
    }
}
