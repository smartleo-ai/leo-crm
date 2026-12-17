<?php

// Open CRM in a person's Leo signs them in to Leo CRM, with no password (Mike, 17 Dec 2026: "When
// someone turns on the CRM and you try and login it asks for the email and then the password. There is
// no password so it gives an error then you need to say forgot password"). Their Leo has already signed
// them in, by the email the house gave their CRM account, so the house asks `provision.php` for a
// sign in good once and for two minutes, and their browser is sent to it.
//
// Registers one route, GET /leo/sign-in/{token}, answered by `SignInController`. Copied into Relaticle at
// build time and registered by `signin.sh`.

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\Leo\SignInController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class LeoSignInServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Cached routes already hold it: the image caches them on start, with this provider booted.
        if ($this->app->routesAreCached()) {
            return;
        }
        Route::middleware(['web', 'throttle:20,1'])
            ->get('/leo/sign-in/{token}', SignInController::class)
            ->where('token', '[A-Za-z0-9]{48}')
            ->name('leo.sign-in');
    }
}
