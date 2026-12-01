<?php

// Makes one business its workspace in the house's Relaticle, and the key its Leo reads and writes
// with. Run by `house.php` only, with the request as JSON on standard input; answers JSON on
// standard output. It sits beside Relaticle and calls Relaticle's own actions, the ones its sign up
// and its Access Tokens page call, so a workspace made here is the same as one made by hand.
//
// The administrator is a Relaticle account of their own, in their name, emailed a link to choose a
// password. The key is NOT theirs: Relaticle deletes every key a person holds when they reset their
// password or end their other sessions (`RevokeUserTokens`), which took Leo's key the first time Mike
// set his (1 Dec 2026). So each workspace has a member of its own called Leo, with no inbox and no
// way to sign in, and the key is Leo's, pinned to the workspace, reading that workspace and nothing
// else. Asked again for a business that has its workspace, by the same administrator, it gives Leo a
// new key in place of the old: the way back when Leo has lost its key.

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

/** The workspace's own Leo: a member that holds the key and is never signed in as. */
function leo_member(Workspace $workspace): User
{
    $email = 'leo+'.$workspace->getKey().'@members.smartleo.ai';
    $leo = User::query()->where('email', $email)->first();
    if (! $leo instanceof User) {
        $leo = User::query()->create(['name' => 'Leo', 'email' => $email, 'password' => Str::random(64)]);
        $leo->forceFill(['email_verified_at' => now()])->save();
    }
    if (! $leo->belongsToWorkspace($workspace)) {
        $workspace->users()->attach($leo, ['role' => 'member']);
    }

    return $leo->fresh();
}

function leo_key(Workspace $workspace): string
{
    $leo = leo_member($workspace);
    $leo->tokens()->delete();
    $token = $leo->createToken('Leo', $leo->grantableTokenPermissions($workspace->getKey()));
    $token->accessToken->forceFill(['workspace_id' => $workspace->getKey(), 'expires_at' => null])->save();

    return $token->plainTextToken;
}

$existing = Workspace::query()->where('slug', $handle)->first();
if ($existing instanceof Workspace) {
    $owner = User::query()->find($existing->user_id);
    if (! $owner instanceof User || strtolower((string) $owner->email) !== $email) {
        answer(409, ['error' => 'That business already has a CRM, made by someone else.']);
    }
    try {
        $key = DB::transaction(fn (): string => leo_key($existing));
    } catch (Throwable $e) {
        answer(500, ['error' => 'Leo was not given a new key: '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 300)]);
    }
    answer(200, ['workspace' => $existing->getKey(), 'key' => $key, 'new_account' => false, 'again' => true]);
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

        return ['workspace' => $workspace->getKey(), 'key' => leo_key($workspace), 'new_account' => $user->wasRecentlyCreated];
    });
    if ($made['new_account']) {
        // Relaticle signs in with a password, so a new administrator is sent the link to choose one.
        $made['password_link'] = Password::broker()->sendResetLink(['email' => $email]) === Password::RESET_LINK_SENT;
    }
} catch (Throwable $e) {
    answer(500, ['error' => 'The workspace was not made: '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 300)]);
}

answer(200, $made);
