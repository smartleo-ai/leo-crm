<?php

// Many people in one request, found by email: a store's customers into Leo CRM in under an hour (ticket
// 244, Mike's go 17 Dec 2026). The online store pack's customer sync wrote one person a call, a find and
// then a write, about six seconds each: Premium Puzzles' 14,614 buyers were to take a day and a half, and
// the run died with a third of them in. Here a call carries up to 200 people, found in one query, and
// each is written with Relaticle's own actions, normalised and checked as its own API checks them, so a
// person written here is the same as one written by its upsert.
//
// POST /api/v1/leo/people/bulk, with the workspace's key, behind the same middleware as Relaticle's API:
//   {"people": [{"email": "a@b.com", "name": "A B", "custom_fields": {"shop_orders": 3, ...}}, ...]}
// Answers {"added", "updated", "unchanged", "refused", "results": [{"i", "id", "status", "before"?, "error"?}]},
// one result for each person sent, in order, by their place in the list: no email or name is sent back.
// An updated person's result holds what the fields sent held before, so the sync can undo it.
// A person somebody already has keeps their name; only the fields sent are changed. Never deletes.

declare(strict_types=1);

namespace App\Http\Controllers\Leo;

use App\Actions\People\CreatePeople;
use App\Actions\People\UpdatePeople;
use App\Http\Resources\V1\PeopleResource;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\People;
use App\Models\User;
use App\Rules\ValidCustomFields;
use App\Support\CustomFields\CustomFieldInput;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

final readonly class PeopleBulkController
{
    public const int MOST = 200;

    public function __invoke(Request $request, CreatePeople $create, UpdatePeople $update, CustomFieldInput $input,
        #[CurrentUser] User $user): JsonResponse
    {
        $people = $request->input('people');
        if (! is_array($people) || $people === [] || count($people) > self::MOST || ! array_is_list($people)) {
            return response()->json(['message' => 'Send "people": a list of 1 to '.self::MOST.' people.'], 422);
        }
        $workspace = (string) $user->currentWorkspace->getKey();
        $emailField = CustomField::query()->withoutGlobalScopes()->where('tenant_id', $workspace)
            ->where('entity_type', 'people')->where('code', 'emails')->active()->first();
        if (! $emailField instanceof CustomField) {
            return response()->json(['message' => 'This workspace has no Emails field on people.'], 422);
        }

        $emails = [];
        foreach ($people as $i => $p) {
            $email = is_array($p) ? mb_strtolower(trim((string) ($p['email'] ?? ''))) : '';
            $emails[$i] = filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strlen($email) <= 255 ? $email : null;
        }
        $found = $this->found($workspace, $emailField, array_values(array_unique(array_filter($emails))));

        $results = [];
        $counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'refused' => 0];
        foreach ($people as $i => $p) {
            $email = $emails[$i];
            $refuse = function (string $why) use ($i, &$results, &$counts): void {
                $results[] = ['i' => $i, 'id' => null, 'status' => 'refused', 'error' => mb_substr($why, 0, 300)];
                $counts['refused']++;
            };
            if ($email === null) {
                $refuse('No email address that can be used.');
                continue;
            }
            $ids = $found[$email] ?? [];
            if (count($ids) > 1) {
                $refuse('More than one person holds this email. Merge them in the CRM, then send again.');
                continue;
            }
            $fields = is_array($p['custom_fields'] ?? null) ? $p['custom_fields'] : [];
            unset($fields['emails']);
            $person = $ids ? People::query()->find($ids[0]) : null;
            try {
                if ($person instanceof People) {
                    if ($fields === []) {
                        $results[] = ['i' => $i, 'id' => $person->getKey(), 'status' => 'unchanged'];
                        $counts['unchanged']++;
                        continue;
                    }
                    $fields = $this->checked($input, $workspace, $fields, $person);
                    // What the fields sent held before, as the API reads them, so a sync can put them back.
                    $had = (array) ((new PeopleResource($person->load('customFieldValues.customField.options')))
                        ->toArray($request)['custom_fields'] ?? []);
                    $before = array_map(fn (string $code): mixed => $had[$code] ?? null, array_combine(array_keys($fields), array_keys($fields)));
                    $update->execute($user, $person, ['custom_fields' => $fields]);
                    $results[] = ['i' => $i, 'id' => $person->getKey(), 'status' => 'updated', 'before' => $before];
                    $counts['updated']++;
                } else {
                    $name = mb_substr(trim((string) ($p['name'] ?? '')) ?: $email, 0, 255);
                    $fields = $this->checked($input, $workspace, ['emails' => [$email]] + $fields, null);
                    $made = $create->execute($user, ['name' => $name, 'custom_fields' => $fields]);
                    // A second line in the same call with this email finds the one just made.
                    $found[$email] = [(string) $made->getKey()];
                    $results[] = ['i' => $i, 'id' => $made->getKey(), 'status' => 'added'];
                    $counts['added']++;
                }
            } catch (Throwable $e) {
                $refuse(class_basename($e).': '.$e->getMessage());
            }
        }

        return response()->json($counts + ['results' => $results]);
    }

    /**
     * Each email given, to the ids of the people in this workspace who hold it: one query for the whole
     * list, where Relaticle's upsert asks once a person.
     *
     * @param  array<int, string>  $emails
     * @return array<string, array<int, string>>
     */
    private function found(string $workspace, CustomField $field, array $emails): array
    {
        if ($emails === []) {
            return [];
        }
        $rows = CustomFieldValue::query()->withoutGlobalScopes()
            ->selectRaw('entity_id, lower(element.value) as email')
            ->fromRaw("custom_field_values, jsonb_array_elements_text(case when jsonb_typeof(json_value::jsonb) = 'array' "
                ."then json_value::jsonb else jsonb_build_array(json_value::jsonb) end) as element(value)")
            ->where((string) config('custom-fields.database.column_names.tenant_foreign_key'), $workspace)
            ->where('entity_type', (new People)->getMorphClass())
            ->where('custom_field_id', $field->getKey())
            ->whereNotNull('json_value')
            ->whereRaw('lower(element.value) = any(?::text[])', ['{'.implode(',', array_map(
                fn (string $e): string => '"'.addcslashes($e, '"\\').'"', $emails)).'}'])
            ->get();
        $live = People::query()->whereIn('id', $rows->pluck('entity_id')->unique()->all())->pluck('id')
            ->map(fn ($id): string => (string) $id)->flip();
        $out = [];
        foreach ($rows as $row) {
            if ($live->has((string) $row->entity_id)) {
                $out[$row->email][] = (string) $row->entity_id;
            }
        }

        return array_map(fn (array $ids): array => array_values(array_unique($ids)), $out);
    }

    /**
     * The fields as Relaticle's own API takes them: normalised, then checked by its rules.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function checked(CustomFieldInput $input, string $workspace, array $fields, ?People $person): array
    {
        $fields = $input->normalize($workspace, 'people', $fields);
        $rules = (new ValidCustomFields($workspace, 'people', isUpdate: $person instanceof People,
            ignoreEntityId: $person?->getKey()))->toRules($fields);
        Validator::make(['custom_fields' => $fields], $rules)->validate();

        return $fields;
    }
}
