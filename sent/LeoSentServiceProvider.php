<?php

// Registers POST /api/v1/leo/emails/sent (`SentEmailsController`): what went out to many people at once,
// so Leo knows. Behind the same middleware as Relaticle's own API (its routes/api.php), as `bulk/` is, so
// it takes the workspace's key, reads that workspace alone and needs the key's read ability. A POST only so
// that the address of the person asking travels in the body, never in a web address. Copied into
// Relaticle at build time and registered by `sent.sh`.

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\Leo\SentEmailsController;
use App\Http\Middleware\EnsureHostedWorkspaceAccess;
use App\Http\Middleware\EnsureTokenHasAbility;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Http\Middleware\SetCurrentSource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class LeoSentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Cached routes already hold it: the image caches them on start, with this provider booted.
        if ($this->app->routesAreCached()) {
            return;
        }
        Route::prefix('api/v1')
            ->middleware(['api', ForceJsonResponse::class, 'auth:sanctum,api', SetApiWorkspaceContext::class, 'throttle:60,1',
                EnsureTokenHasAbility::class, SetCurrentSource::class.':api', EnsureHostedWorkspaceAccess::class,
                EnsureTokenHasAbility::class.':read'])
            ->post('leo/emails/sent', SentEmailsController::class)
            ->name('leo.emails.sent');
    }
}
