<?php

// The sign in a person's Leo hands them when they press Open CRM (`LeoSignInServiceProvider`). The token
// was made by `provision.php` and kept in the cache under its hash, for two minutes; it is taken out as it
// is read, so it signs in once. Signing in goes through Relaticle's own BeginAuthentication, as its Google
// and Microsoft sign ins do, so somebody who has switched on two factor is still asked for their code.
// They land on the business's own workspace, the one whose Leo sent them.

declare(strict_types=1);

namespace App\Http\Controllers\Leo;

use App\Actions\Auth\BeginAuthentication;
use App\Enums\AuthMethod;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final readonly class SignInController
{
    public function __construct(private BeginAuthentication $beginAuthentication) {}

    public function __invoke(Request $request, string $token): RedirectResponse
    {
        $grant = Cache::pull('leo.sign-in:'.hash('sha256', $token));
        $user = is_array($grant) ? User::query()->find($grant['user'] ?? null) : null;
        $workspace = is_array($grant) ? Workspace::query()->find($grant['workspace'] ?? null) : null;

        if (! $user instanceof User || ! $workspace instanceof Workspace || ! $user->belongsToWorkspace($workspace)) {
            return redirect()->to(filament()->getPanel('app')->getLoginUrl())
                ->with('error', 'That sign in has been used or has run out. Press Open CRM in Leo again.');
        }

        if ((string) $user->current_workspace_id !== (string) $workspace->getKey()) {
            $user->forceFill(['current_workspace_id' => $workspace->getKey()])->save();
        }
        // Wherever they were last headed belongs to whoever was signed in here before.
        $request->session()->forget('url.intended');

        return redirect()->to($this->beginAuthentication->execute($user->fresh(), AuthMethod::EMAIL, null));
    }
}
