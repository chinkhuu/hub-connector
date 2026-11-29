<?php

namespace Chinkhuu\HubConnector\Support;

final class Page
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function __construct(
        public readonly array $rows,
        public readonly ?string $nextCursor,
        public readonly bool $hasMore,
    ) {}
}
