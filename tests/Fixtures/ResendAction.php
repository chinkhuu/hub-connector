<?php

namespace Chinkhuu\HubConnector\Tests\Fixtures;

use Chinkhuu\HubConnector\Action;
use Chinkhuu\HubConnector\ActionResult;
use Chinkhuu\HubConnector\Contracts\AcceptsInput;

/**
 * Stands in for sending a paid invoice's result to a corrected address. The
 * switch and the limit come from the config, as they would on a real site.
 */
class ResendAction extends Action implements AcceptsInput
{
    /**
     * The input the last call received, so a test can see exactly what reached the action.
     *
     * @var array<string, mixed>|null
     */
    public static ?array $received = null;

    public function name(): string
    {
        return 'resend';
    }

    public function stream(): string
    {
        return 'orders';
    }

    public function enabled(): bool
    {
        return (bool) config('hub.testing.resend_enabled', true);
    }

    public function dailyLimit(): ?int
    {
        return config('hub.testing.resend_daily_limit');
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'note' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function handle(string $id, array $input = []): ActionResult
    {
        self::$received = $input;

        $invoice = Invoice::query()->find($id);

        if ($invoice === null) {
            return new ActionResult('not_found');
        }

        if ($invoice->email === $input['email']) {
            return new ActionResult('already_sent');
        }

        $invoice->update(['email' => $input['email']]);

        return new ActionResult('sent', changed: true);
    }
}
