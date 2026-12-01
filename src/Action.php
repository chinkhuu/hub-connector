<?php

namespace Chinkhuu\HubConnector;

/**
 * Something the hub may ask this site to do to one row of a stream, such as
 * checking a pending invoice with the payment provider.
 *
 * Actions change data, so they are signed with their own secret and stay
 * switched off until that secret is configured.
 */
abstract class Action
{
    /**
     * Unique name of the action: lowercase letters, digits and underscores.
     */
    abstract public function name(): string;

    /**
     * The name of the stream whose rows this action works on.
     */
    abstract public function stream(): string;

    /**
     * Do the work for the row with the given key and say what happened.
     *
     * Reuse the site's own code path so the result is the same as if the site
     * had done it itself, and make it safe to run twice on the same row.
     */
    abstract public function handle(string $id): ActionResult;

    public function description(): ?string
    {
        return null;
    }
}
