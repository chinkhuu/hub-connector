<?php

namespace Chinkhuu\HubConnector\Contracts;

use Chinkhuu\HubConnector\ActionResult;

/**
 * Implemented by an action that needs more from the hub than the key of a row,
 * such as a new contact to deliver to or the reason for a manual change.
 */
interface AcceptsInput
{
    /**
     * Validation rules for what the hub sends along, keyed by field.
     *
     * The connector validates the input before the action runs, and only the
     * fields named here reach it.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Do the work for the row with the given key and say what happened.
     *
     * @param  array<string, mixed>  $input  The validated input.
     */
    public function handle(string $id, array $input = []): ActionResult;
}
