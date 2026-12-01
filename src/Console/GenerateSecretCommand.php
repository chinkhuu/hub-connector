<?php

namespace Chinkhuu\HubConnector\Console;

use Illuminate\Console\Command;

class GenerateSecretCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'hub:secret {--action : Generate the secret that signs actions instead of the read secret}';

    /**
     * @var string
     */
    protected $description = 'Generate a signing secret for the hub connector';

    public function handle(): int
    {
        $this->line(($this->option('action') ? 'HUB_ACTION_SECRET=' : 'HUB_READ_SECRET=').bin2hex(random_bytes(32)));

        $this->newLine();
        $this->components->info('Add this line to the site .env and store the same value for this site on the hub.');

        return self::SUCCESS;
    }
}
