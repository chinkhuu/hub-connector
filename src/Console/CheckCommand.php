<?php

namespace Chinkhuu\HubConnector\Console;

use Chinkhuu\HubConnector\HubConnector;
use Illuminate\Console\Command;

class CheckCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'hub:check';

    /**
     * @var string
     */
    protected $description = 'Show whether the hub connector is ready and what each stream would export';

    public function handle(HubConnector $hub): int
    {
        $problems = $this->problems($hub);

        $this->components->twoColumnDetail('Connector version', HubConnector::VERSION);
        $this->components->twoColumnDetail('Key ID', $hub->keyId() !== '' ? $hub->keyId() : '-');
        $this->components->twoColumnDetail('Adapter', $hub->adapterClass() ?? '-');
        $this->components->twoColumnDetail('Timezone', $hub->timezone());
        $this->components->twoColumnDetail('IP restriction', $hub->allowedIps() !== [] ? implode(', ', $hub->allowedIps()) : 'none (signature only)');
        $this->components->twoColumnDetail('Actions', $this->actions($hub));

        if ($problems !== []) {
            $this->newLine();

            foreach ($problems as $problem) {
                $this->components->error($problem);
            }

            return self::FAILURE;
        }

        $rows = [];

        foreach ($hub->streams() as $stream) {
            $totals = $hub->reader($stream)->totals();

            $rows[] = [
                $stream->name(),
                $stream->kind(),
                number_format($totals['count']),
                number_format($totals['amount']),
                number_format($totals['paid_count']),
                number_format($totals['paid_amount']),
            ];
        }

        $this->newLine();
        $this->table(['Stream', 'Kind', 'Rows', 'Amount', 'Paid rows', 'Paid amount'], $rows);
        $this->components->info('The hub connector is ready.');

        return self::SUCCESS;
    }

    protected function actions(HubConnector $hub): string
    {
        if ($hub->adapterClass() === null || $hub->definedActions() === []) {
            return 'none defined';
        }

        $names = implode(', ', array_keys($hub->definedActions()));

        return match (true) {
            $hub->actionsEnabled() => $this->offered($hub),
            $hub->secrets('action') === [] => "off: {$names} (set HUB_ACTION_SECRET to switch on)",
            default => "off: {$names} (HUB_ACTION_SECRET must differ from HUB_READ_SECRET)",
        };
    }

    /**
     * The actions the hub may run now, and those the site has switched off itself.
     */
    protected function offered(HubConnector $hub): string
    {
        $enabled = array_keys($hub->actions());
        $switchedOff = array_diff(array_keys($hub->definedActions()), $enabled);

        return implode('; ', array_filter([
            $enabled === [] ? null : 'enabled: '.implode(', ', $enabled),
            $switchedOff === [] ? null : 'switched off: '.implode(', ', $switchedOff),
        ]));
    }

    /**
     * @return array<int, string>
     */
    protected function problems(HubConnector $hub): array
    {
        $problems = [];

        if (! config('hub.enabled', true)) {
            $problems[] = 'HUB_ENABLED is false.';
        }

        if ($hub->keyId() === '') {
            $problems[] = 'HUB_KEY_ID is not set.';
        }

        if ($hub->secrets('read') === []) {
            $problems[] = 'HUB_READ_SECRET is missing or shorter than '.HubConnector::MINIMUM_SECRET_LENGTH.' characters. Run hub:secret to generate one.';
        }

        if ($hub->adapterClass() === null) {
            $problems[] = 'config/hub.php does not name an adapter that implements HubAdapter.';
        }

        return $problems;
    }
}
