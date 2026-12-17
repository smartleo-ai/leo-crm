<?php

// Makes one business its workspace in the house's Relaticle, and the key its Leo reads and writes
// with. Run by `house.php` only, with the request as JSON on standard input; answers JSON on
// standard output. It sits beside Relaticle and calls Relaticle's own actions, the ones its sign up
// and its Access Tokens page call, so a workspace made here is the same as one made by hand.
//
// The administrator is a Relaticle account of their own, in their name, signed in by Open CRM in their
// Leo with no password to choose (`leo_sign_in`, 17 Dec 2026). The key is NOT theirs: Relaticle deletes every key a person holds when they reset their
// password or end their other sessions (`RevokeUserTokens`), which took Leo's key the first time Mike
// set his (1 Dec 2026). So each workspace has a member of its own called Leo, with no inbox and no
// way to sign in, and the key is Leo's, pinned to the workspace, reading that workspace and nothing
// else. Asked again for a business that has its workspace, by the same administrator, it gives Leo a
// new key in place of the old: the way back when Leo has lost its key.

declare(strict_types=1);

use App\Actions\CustomFields\CreateCustomField;
use App\Actions\Jetstream\CreateWorkspace;
use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Models\CustomField;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
    answer(400, ['error' => "A workspace needs the business's short name, its name, and the person's name and email."]);
}

$handle = 'leo-'.$slug;
const LEO_SALES_VIEW = 'Sales table';

// Somebody in a business's Leo given their own sign in to its CRM (Mike, 2 Dec 2026: the owners of every
// Leo brain and anyone they bring in can amend the CRM). Asked by their Leo when they press Open CRM, never
// on a clock. Leo's administrator is an Admin there; everybody else a Member, who adds, changes and deletes
// records but not the fields or the people. A role given in the CRM by hand is never lowered: an Admin
// made by the owner stays one. Each time, they are given a sign in good once and for two minutes, which
// their Leo opens for them (Mike, 17 Dec 2026): no password to choose, no email to wait for.
if (($asked['action'] ?? '') === 'member') {
    $role = ($asked['role'] ?? '') === 'admin' ? 'admin' : 'member';
    $workspace = Workspace::query()->where('slug', $handle)->first();
    if (! $workspace instanceof Workspace) {
        answer(404, ['error' => 'This business has no CRM yet.']);
    }
    // A workspace made before a field Leo gives every one has it given now, when anybody opens the CRM.
    rescue(fn () => leo_x_field($workspace), report: false);
    if (! empty($asked['shop'])) {
        rescue(fn () => leo_shop_fields($workspace), report: false);
    }
    try {
        $made = DB::transaction(function () use ($workspace, $email, $name, $role): array {
            $user = User::query()->where('email', $email)->first();
            $new = false;
            if (! $user instanceof User) {
                $user = User::query()->create(['name' => mb_substr($name, 0, 80), 'email' => $email, 'password' => Str::random(64)]);
                $user->forceFill(['email_verified_at' => now()])->save();
                $new = true;
            }
            if ((string) $workspace->user_id === (string) $user->getKey()) {
                return ['role' => 'owner', 'new_account' => $new, 'user' => $user];
            }
            $had = $workspace->users()->where('users.id', $user->getKey())->first()?->membership?->role;
            if ($had === null) {
                $workspace->users()->attach($user, ['role' => $role]);
                $had = $role;
            } elseif ($role === 'admin' && $had !== 'admin') {
                $workspace->users()->updateExistingPivot($user->getKey(), ['role' => 'admin']);
                $had = 'admin';
            }
            if ($user->current_workspace_id === null) {
                $user->forceFill(['current_workspace_id' => $workspace->getKey()])->save();
            }

            return ['role' => $had, 'new_account' => $new, 'user' => $user];
        });
        $made['sign_in'] = leo_sign_in($made['user'], $workspace);
        unset($made['user']);
    } catch (Throwable $e) {
        answer(500, ['error' => 'They were not added: '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 300)]);
    }
    // The house owner's own Leo only: Ian's sales table (ticket 238). After they are added, so it is first for them too.
    if (! empty($asked['sales'])) {
        rescue(fn () => leo_sales($workspace), report: true);
    }
    answer(200, $made);
}

/**
 * A sign in to the CRM for somebody their Leo has signed in already: the path to send their browser to,
 * good once and for two minutes (`signin/SignInController.php` takes it). Only the token's hash is kept.
 */
function leo_sign_in(User $user, Workspace $workspace): string
{
    $token = Str::random(48);
    Cache::put('leo.sign-in:'.hash('sha256', $token),
        ['user' => (string) $user->getKey(), 'workspace' => (string) $workspace->getKey()], now()->addMinutes(2));

    return '/leo/sign-in/'.$token;
}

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

/**
 * An X field on people, beside LinkedIn, for the Leo CRM button on X profiles (2 Dec 2026). Made with
 * Relaticle's own action, as its settings page makes one, in the owner's name; once only.
 */
function leo_x_field(Workspace $workspace): void
{
    leo_field($workspace, ['entity_type' => 'people', 'type' => 'link', 'name' => 'X', 'code' => 'x']);
    // The sector a lead's business is in, on the deal itself, so every pipeline board shows it and filters
    // by it (Mike, 3 Dec 2026). On the deal, not the company: most deals have no company. The options
    // follow the companies' Industry, with Finance; more are added in the CRM's own field settings.
    // On people too (Mike, 4 Dec 2026): a lead is often a person with no company, and their page shows it as
    // a card under Highlights (`people-overview.sh`). The same options, so a list grouped by it lines up.
    $sectors = array_map(fn (string $o): array => ['name' => $o], ['Ecommerce', 'Finance', 'Accounting', 'Construction',
        'Mortgage broking', 'Non profit', 'Professional services', 'Other']);
    leo_field($workspace, ['entity_type' => 'opportunity', 'type' => 'select', 'name' => 'Sector', 'code' => 'sector', 'options' => $sectors]);
    leo_field($workspace, ['entity_type' => 'people', 'type' => 'select', 'name' => 'Sector', 'code' => 'sector', 'options' => $sectors]);
}

/**
 * The store's fields on people, for a business with a store connected (Mike, 14 Dec 2026: the customer
 * sync goes to Leo CRM by default, in place of Attio). Filled by the online store pack's customer sync,
 * from the store's own figures; read by Leo as who bought. Made once, on Turn on and whenever anybody
 * opens the CRM from Leo, so a workspace made before the store was connected has them given later.
 */
function leo_shop_fields(Workspace $workspace): void
{
    foreach ([
        ['type' => 'number', 'name' => 'Orders', 'code' => 'shop_orders'],
        ['type' => 'currency', 'name' => 'Spent', 'code' => 'shop_spent'],
        ['type' => 'date', 'name' => 'First order', 'code' => 'shop_first_order'],
        ['type' => 'date', 'name' => 'Last order', 'code' => 'shop_last_order'],
        ['type' => 'text', 'name' => 'Location', 'code' => 'shop_location'],
        ['type' => 'text', 'name' => 'Store tags', 'code' => 'shop_tags'],
        ['type' => 'link', 'name' => 'In the store', 'code' => 'shop_customer'],
        ['type' => 'toggle', 'name' => 'Takes emails', 'code' => 'shop_accepts_email'],
    ] as $field) {
        // One at a time, so a type this Relaticle does not know leaves the others made.
        rescue(fn () => leo_field($workspace, ['entity_type' => 'people'] + $field), report: false);
    }
}

/**
 * Ian's sales table (ticket 238, Mike's go 16 Dec 2026), in the house owner's own workspace only: the fields
 * the house writes on each business's deal from its own records, never typed (Signed up, Usage minutes,
 * Connections, Users), Staff for how many people the business has, typed or told to Leo, and a view called
 * Sales table on Opportunities with one row per business: Business, Industry, Stage (Prospecting, Won,
 * Lost), Sign-up date, Days since sign-up, Usage (hours), Connections, Users, Staff and Comms. Stage, Days,
 * Usage and Comms are worked out by `sales/SalesColumns.php`. The view is made once, in the owner's name, so
 * it shows for everybody (`company-views.sh`), and put first for everybody in the workspace then, so it is
 * what the CRM opens on; anybody may move it after. Made when anybody opens the CRM from that Leo.
 */
function leo_sales(Workspace $workspace): void
{
    foreach ([
        ['type' => 'date', 'name' => 'Signed up', 'code' => 'signed_up'],
        ['type' => 'number', 'name' => 'Usage minutes', 'code' => 'usage_minutes'],
        ['type' => 'number', 'name' => 'Connections', 'code' => 'connections'],
        ['type' => 'number', 'name' => 'Users', 'code' => 'users'],
        ['type' => 'number', 'name' => 'Staff', 'code' => 'staff'],
    ] as $field) {
        rescue(fn () => leo_field($workspace, ['entity_type' => 'opportunity'] + $field), report: false);
    }

    $owner = $workspace->user_id;
    $made = SavedView::query()->withoutGlobalScopes()->where('workspace_id', $workspace->getKey())
        ->where('user_id', $owner)->where('entity', CrmEntity::Opportunity)->where('name', LEO_SALES_VIEW)->exists();
    if ($made) {
        return;
    }
    $shown = ['name', 'custom_fields.sector', 'leo_status', 'custom_fields.signed_up', 'leo_days_since_signup',
        'leo_usage_hours', 'custom_fields.connections', 'custom_fields.users', 'custom_fields.staff', 'leo_comms'];
    // Every other column is named too, hidden, or a view shows it after its own: Relaticle's own columns
    // and every other field deals have now. A field made later shows at the end until someone hides it.
    $others = CustomField::query()->withoutGlobalScopes()->where('tenant_id', $workspace->getKey())
        ->where('entity_type', 'opportunity')->pluck('code')
        ->map(fn (string $code): string => 'custom_fields.'.$code)
        ->merge(['creator.name', 'created_at', 'updated_at', 'deleted_at'])
        ->reject(fn (string $name): bool => in_array($name, $shown, true))->values()->all();
    $columns = [
        ...array_map(fn (string $name): array => ['type' => 'column', 'name' => $name, 'isToggled' => true], $shown),
        ...array_map(fn (string $name): array => ['type' => 'column', 'name' => $name, 'isToggled' => false], $others),
    ];
    $view = new SavedView;
    $view->forceFill([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $owner,
        'entity' => CrmEntity::Opportunity,
        'type' => SavedViewType::Table,
        'name' => LEO_SALES_VIEW,
        'state' => new TableStateData(
            columns: $columns,
            labels: ['name' => 'Business', 'custom_fields.sector' => 'Industry', 'leo_status' => 'Stage',
                'custom_fields.signed_up' => 'Sign-up date', 'custom_fields.staff' => 'Staff'],
        ),
    ])->save();

    // The owner is not among a workspace's members in Relaticle, so is added here.
    foreach ($workspace->users()->get()->push(User::query()->find($owner))->filter() as $user) {
        if (str_ends_with((string) $user->email, '@members.smartleo.ai')) {
            continue;
        }
        $preference = TablePreference::query()->withoutGlobalScopes()->firstOrCreate(
            ['user_id' => $user->getKey(), 'workspace_id' => $workspace->getKey(), 'entity' => CrmEntity::Opportunity],
            ['state' => new TableStateData],
        );
        $order = array_values(array_diff($preference->view_order ?? [], [$view->getKey()]));
        $preference->forceFill(['view_order' => [$view->getKey(), ...$order]])->save();
    }
}

/** One field Leo gives every workspace, made once, with Relaticle's own action in the owner's name. */
function leo_field(Workspace $workspace, array $field): void
{
    $has = CustomField::query()->withoutGlobalScopes()->where('tenant_id', $workspace->getKey())
        ->where('entity_type', $field['entity_type'])->where('code', $field['code'])->exists();
    $owner = User::query()->find($workspace->user_id);
    if ($has || ! $owner instanceof User) {
        return;
    }
    $was = $owner->current_workspace_id;
    $owner->forceFill(['current_workspace_id' => $workspace->getKey()])->save();
    try {
        resolve(CreateCustomField::class)->execute($owner->fresh(), $field);
    } finally {
        $owner->forceFill(['current_workspace_id' => $was])->save();
    }
}

$existing = Workspace::query()->where('slug', $handle)->first();
if ($existing instanceof Workspace) {
    $owner = User::query()->find($existing->user_id);
    if (! $owner instanceof User || strtolower((string) $owner->email) !== $email) {
        answer(409, ['error' => 'That business already has a CRM, made by someone else.']);
    }
    try {
        $key = DB::transaction(fn (): string => leo_key($existing));
        // A workspace made before the X field has it given now, on its next Turn on.
        rescue(fn () => leo_x_field($existing), report: false);
        if (! empty($asked['shop'])) {
            rescue(fn () => leo_shop_fields($existing), report: false);
        }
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

        leo_x_field($workspace);
        if (! empty($asked['shop'])) {
            rescue(fn () => leo_shop_fields($workspace), report: false);
        }

        return ['workspace' => $workspace->getKey(), 'key' => leo_key($workspace), 'new_account' => $user->wasRecentlyCreated];
    });
    // No password email: Open CRM in their Leo signs them in (`leo_sign_in`). Forgot password on the CRM's
    // own sign in page still gives them one, for signing in without Leo.
} catch (Throwable $e) {
    answer(500, ['error' => 'The workspace was not made: '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 300)]);
}

answer(200, $made);
