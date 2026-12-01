<?php

namespace Chinkhuu\HubConnector;

use Chinkhuu\HubConnector\Console\CheckCommand;
use Chinkhuu\HubConnector\Console\GenerateSecretCommand;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class HubServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/hub.php', 'hub');

        $this->app->singleton(HubConnector::class, fn ($app): HubConnector => new HubConnector($app, $app['config']));
    }

    public function boot(): void
    {
        RateLimiter::for('hub', fn (Request $request): Limit => Limit::perMinute(
            max(1, (int) config('hub.rate_limit', 120)),
        )->by('hub:'.$request->ip()));

        RateLimiter::for('hub-actions', fn (Request $request): Limit => Limit::perMinute(
            max(1, (int) config('hub.action_rate_limit', 30)),
        )->by('hub-actions:'.$request->ip()));

        $this->loadRoutesFrom(__DIR__.'/../routes/hub.php');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/hub.php' => config_path('hub.php'),
            ], 'hub-config');

            $this->commands([
                CheckCommand::class,
                GenerateSecretCommand::class,
            ]);
        }
    }
}
