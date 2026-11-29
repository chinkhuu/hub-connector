<?php

namespace Chinkhuu\HubConnector\Tests\Fixtures;

use Chinkhuu\HubConnector\Contracts\HubAdapter;

class TestAdapter implements HubAdapter
{
    public function streams(): array
    {
        return [
            new InvoiceStream,
            new ExpenseStream,
        ];
    }
}
