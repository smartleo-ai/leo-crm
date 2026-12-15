<?php

// The fields the Leo house writes deals by, locked to the workspace's owner (Mike, 4 Dec 2026). The house
// puts a signup on Pipeline before Launch by the fields' codes and their options' names (Stage "Signed up",
// Pipeline "Pipeline before Launch"), so a stage renamed or removed by anybody else, on the field settings
// page or by renaming a column on a board, would leave the house writing to something that is no longer
// there. Only the owner may rename, retype, switch off or delete these fields, or rename or delete their
// options. Everybody may still add an option, recolour or reorder them, and move deals between them.
//
// Guarded on the models themselves, so every way in is covered: the settings page, the board, the API.
// Nothing signed in (the house's own provisioning, migrations) is never stopped. Copied into Relaticle at
// build time and registered by `lock.sh`.

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Relaticle\CustomFields\Models\CustomField;
use Relaticle\CustomFields\Models\CustomFieldOption;

final class LeoHouseFieldsServiceProvider extends ServiceProvider
{
    /** entity type => the codes of the fields the house writes */
    public const array LOCKED = [
        'opportunity' => ['stage', 'pipeline', 'came_from', 'plan', 'allowance_used', 'amount',
            // Ian's sales table (ticket 238): written by the house from each business's own records.
            'signed_up', 'usage_minutes', 'connections', 'users'],
    ];

    private const array FIELD_KEYS = ['code', 'name', 'type', 'entity_type', 'active', 'tenant_id'];

    public function boot(): void
    {
        foreach (['updating', 'deleting'] as $event) {
            Event::listen("eloquent.{$event}: *", function (string $name, array $data) use ($event): void {
                $model = $data[0] ?? null;
                if ($model instanceof CustomField) {
                    $this->field($model, $event);
                } elseif ($model instanceof CustomFieldOption) {
                    $this->option($model, $event);
                }
            });
        }
    }

    private function field(CustomField $field, string $event): void
    {
        if (! self::locked((string) $field->getOriginal('entity_type'), (string) $field->getOriginal('code'))) {
            return;
        }
        if ($event === 'deleting' || $field->isDirty(self::FIELD_KEYS)) {
            $this->ownerOnly((string) $field->getOriginal('tenant_id'), '"'.$field->getOriginal('name').'"');
        }
    }

    private function option(CustomFieldOption $option, string $event): void
    {
        if ($event === 'updating' && ! $option->isDirty(['name', 'custom_field_id', 'tenant_id'])) {
            return;
        }
        $field = CustomField::query()->withoutGlobalScopes()->find($option->getOriginal('custom_field_id'));
        if ($field && self::locked((string) $field->entity_type, (string) $field->code)) {
            $this->ownerOnly((string) $field->tenant_id, '"'.$option->getOriginal('name').'" in "'.$field->name.'"');
        }
    }

    public static function locked(string $entity, string $code): bool
    {
        return in_array($code, self::LOCKED[$entity] ?? [], true);
    }

    private function ownerOnly(string $workspaceId, string $what): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }
        $owner = Workspace::query()->withoutGlobalScopes()->whereKey($workspaceId)->value('user_id');
        if ((string) $owner === (string) $user->getKey()) {
            return;
        }
        abort(403, "{$what} is kept by Leo: the house moves deals by it, so only the workspace's owner can rename or remove it. You can still add a new option.");
    }
}
