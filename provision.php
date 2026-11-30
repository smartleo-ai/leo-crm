<?php

// Makes one business its workspace in the house's Relaticle, and the key its Leo reads and writes
// with. Run by `house.php` only, with the request as JSON on standard input; answers JSON on
// standard output. It sits beside Relaticle and calls Relaticle's own actions, the ones its sign up
// and its Access Tokens page call, so a workspace made here is the same as one made by hand.
//
// The administrator is a Relaticle account of their own, in their name. No password is made for
// them: they sign in at the CRM's address with their email, and Relaticle sends the code. The key
// is theirs, pinned to the business's workspace, so it reads that workspace and nothing else even
// when the same person runs a second business here.

declare(strict_types=1);

use App\Actions\Jetstream\CreateWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function answer(int $status, array $body): never
{
    fwrite(STDOUT, json_encode(['status' => $status] + $body));
    exit(0);
}

$asked = json_decode((string) stream_get_contents(STDIN), true);
if (! is_array($asked)) {
    answer(400, ['error' => 'The request was not JSON.']);
}
$slug = strtolower(trim((string) ($asked['slug'] ?? '')));
$business = trim((string) ($asked['business'] ?? ''));
$name = trim((string) ($asked['name'] ?? ''));
$email = strtolower(trim((string) ($asked['email'] ?? '')));
if (! preg_match(Workspace::SLUG_REGEX, $slug) || strlen($slug) > 40 || $business === ''
    || $name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
    answer(400, ['error' => "A workspace needs the business's short name, its name, and the administrator's name and email."]);
}

$handle = 'leo-'.$slug;
if (Workspace::query()->where('slug', $handle)->exists()) {
    answer(409, ['error' => 'That business already has a CRM.']);
}

try {
    $made = DB::transaction(function () use ($email, $name, $business, $handle): array {
        $user = User::query()->where('email', $email)->first();
        if (! $user instanceof User) {
            $user = User::query()->create([
                'name' => mb_substr($name, 0, 80),
                'email' => $email,
                // Never used or shown: they are emailed a link to choose their own (below).
                'password' => Str::random(64),
            ]);
            // The house has their address from their own Leo, where they signed in with it.
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $workspace = resolve(CreateWorkspace::class)->create($user, ['name' => mb_substr($business, 0, 120), 'slug' => $handle]);

        $token = $user->createToken('Leo', $user->grantableTokenPermissions($workspace->getKey()));
        $token->accessToken->forceFill(['workspace_id' => $workspace->getKey(), 'expires_at' => null])->save();

        return ['workspace' => $workspace->getKey(), 'key' => $token->plainTextToken, 'new_account' => $user->wasRecentlyCreated];
    });
    if ($made['new_account']) {
        // Relaticle signs in with a password, so a new administrator is sent the link to choose one.
        $made['password_link'] = Password::broker()->sendResetLink(['email' => $email]) === Password::RESET_LINK_SENT;
    }
} catch (Throwable $e) {
    answer(500, ['error' => 'The workspace was not made: '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 300)]);
}

answer(200, $made);
