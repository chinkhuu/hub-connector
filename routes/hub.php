<?php

use Chinkhuu\HubConnector\Http\Controllers\ActionController;
use Chinkhuu\HubConnector\Http\Controllers\HealthController;
use Chinkhuu\HubConnector\Http\Controllers\ManifestController;
use Chinkhuu\HubConnector\Http\Controllers\StreamController;
use Chinkhuu\HubConnector\Http\Middleware\EnsureHubIsEnabled;
use Chinkhuu\HubConnector\Http\Middleware\VerifyHubSignature;
use Illuminate\Support\Facades\Route;

$routes = Route::prefix(trim((string) config('hub.path', '_hub'), '/').'/v1');

// On an app that serves many hosts the connector answers on one of them only.
$domain = config('hub.domain');

if (is_string($domain) && $domain !== '') {
    $routes->domain($domain);
}

$routes->group(function (): void {
    Route::middleware([
        EnsureHubIsEnabled::class,
        'throttle:hub',
        VerifyHubSignature::class.':read',
    ])->group(function (): void {
        Route::get('health', HealthController::class)->name('hub.health');
        Route::get('manifest', ManifestController::class)->name('hub.manifest');

        Route::get('streams/{stream}', [StreamController::class, 'index'])
            ->where('stream', '[a-z0-9_]+')
            ->name('hub.streams.index');

        Route::get('streams/{stream}/summary', [StreamController::class, 'summary'])
            ->where('stream', '[a-z0-9_]+')
            ->name('hub.streams.summary');
    });

    Route::post('actions/{action}', ActionController::class)
        ->middleware([
            EnsureHubIsEnabled::class.':action',
            'throttle:hub-actions',
            VerifyHubSignature::class.':action',
        ])
        ->where('action', '[a-z0-9_]+')
        ->name('hub.actions.run');
});
