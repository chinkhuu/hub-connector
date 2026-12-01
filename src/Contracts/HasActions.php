<?php

namespace Chinkhuu\HubConnector\Contracts;

use Chinkhuu\HubConnector\Action;

/**
 * Implemented by an adapter whose site lets the hub run actions on its rows.
 */
interface HasActions
{
    /**
     * The actions this site offers to the hub.
     *
     * @return array<int, Action>
     */
    public function actions(): array;
}
