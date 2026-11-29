<?php

namespace Chinkhuu\HubConnector\Contracts;

use Chinkhuu\HubConnector\Stream;

interface HubAdapter
{
    /**
     * The data streams this site exposes to the hub.
     *
     * @return array<int, Stream>
     */
    public function streams(): array;
}
