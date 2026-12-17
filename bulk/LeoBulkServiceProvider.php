<?php

// Registers POST /api/v1/leo/people/bulk (`PeopleBulkController`, ticket 244): many people in one call,
// for loading a store's customers. Behind the same middleware as Relaticle's own API (its routes/api.php),
// so it takes the workspace's key, reads that workspace alone and needs the key's create and update
// abilities. Its own limit in place of Relaticle's per call one: 30 calls a minute is 6,000 people.
// Copied into Relaticle at build time and registered by `bulk.sh`.

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\Leo\PeopleBulkController;
use App\Http\Middleware\EnsureHostedWorkspaceAccess;
use App\Http\Middleware\EnsureTokenHasAbility;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Http\Middleware\SetCurrentSource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class LeoBulkServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Cached routes already hold it: the image caches them on start, with this provider booted.
        if ($this->app->routesAreCached()) {
            return;
        }
        Route::prefix('api/v1')
            ->middleware(['api', ForceJsonResponse::class, 'auth:sanctum,api', SetApiWorkspaceContext::class, 'throttle:30,1',
                EnsureTokenHasAbility::class, SetCurrentSource::class.':api', EnsureHostedWorkspaceAccess::class,
                EnsureTokenHasAbility::class.':create,update'])
            ->post('leo/people/bulk', PeopleBulkController::class)
            ->name('leo.people.bulk');
    }
}
