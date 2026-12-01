<?php

namespace Chinkhuu\HubConnector;

/**
 * What an action did to a row.
 */
final class ActionResult
{
    /**
     * @param  string  $outcome  Short machine-readable result, such as "paid", "unpaid" or "not_found".
     * @param  bool  $changed  Whether the action changed anything on the site.
     * @param  string|null  $message  A sentence for the person who ran the action.
     */
    public function __construct(
        public readonly string $outcome,
        public readonly bool $changed = false,
        public readonly ?string $message = null,
    ) {}
}
