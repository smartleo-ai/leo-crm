<?php

// Ian's sales table (ticket 238, Mike's go 16 Dec 2026): three columns on the Opportunities list that are
// worked out, never typed, so the table reads at a glance and is never out of date.
//
// - Status: Prospecting, Won (green) or Lost (red), from the deal's own Stage. Paying, or a stage saying
//   won (Won, Closed Won), is Won; Left, or a stage saying lost, is Lost; every other stage is still being worked, so Prospecting. Read from the stage the
//   house already moves, so the Pipeline before Launch board and this table can never disagree.
// - Days since sign-up: from the Signed up date the house writes on the deal.
// - Usage (hours): from the minutes of use the house writes (a number field holds whole numbers only).
// - Comms: every communication with them on the deal, emails, meetings and notes, as one count, which
//   opens the deal on its Activity tab (`relation=0`, its first tab), where they are in date order.
//
// Hidden on the plain list; the Sales table view (`sales.sh`, made by `provision.php`) shows them.
// Copied into Relaticle at build time and added to the Opportunities table by `sales.sh`.

declare(strict_types=1);

namespace App\Filament\Leo;

use App\Filament\Resources\OpportunityResource;
use App\Models\Opportunity;
use Filament\Tables\Columns\TextColumn;

final class SalesColumns
{
    /** Stage names read as Won and as Lost: the house's Paying and Left, and any stage saying won or lost. */
    public const string WON = '/^paying$|\\bwon\\b/i';

    public const string LOST = '/^left$|\\blost\\b/i';

    /** @return list<TextColumn> */
    public static function columns(): array
    {
        return [
            TextColumn::make('leo_status')
                ->label('Status')
                ->badge()
                ->getStateUsing(fn (Opportunity $record): ?string => self::status(self::option($record, 'stage')))
                ->color(fn (?string $state): string => match ($state) {
                    'Won' => 'success',
                    'Lost' => 'danger',
                    default => 'gray',
                })
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('leo_days_since_signup')
                ->label('Days since sign-up')
                ->getStateUsing(fn (Opportunity $record): ?int => self::days(self::value($record, 'signed_up')))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('leo_usage_hours')
                ->label('Usage (hours)')
                ->getStateUsing(fn (Opportunity $record): ?string => self::hours(self::value($record, 'usage_minutes')))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('leo_comms')
                ->label('Comms')
                ->getStateUsing(fn (Opportunity $record): int => self::comms($record))
                ->url(fn (Opportunity $record): string => OpportunityResource::getUrl('view', ['record' => $record, 'relation' => '0']))
                ->color('primary')
                ->tooltip('Every email, meeting and note with them, in date order')
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    /** Prospecting, Won or Lost for a stage's name; null when the deal has no stage. */
    public static function status(?string $stage): ?string
    {
        $stage = strtolower(trim((string) $stage));
        if ($stage === '') {
            return null;
        }

        return match (true) {
            preg_match(self::WON, $stage) === 1 => 'Won',
            preg_match(self::LOST, $stage) === 1 => 'Lost',
            default => 'Prospecting',
        };
    }

    /** Whole days from a date to today, never below nought; null with no date. */
    public static function days(mixed $date): ?int
    {
        if ($date === null || $date === '') {
            return null;
        }
        try {
            $day = \Illuminate\Support\Carbon::parse($date)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        return max(0, (int) $day->diffInDays(now()->startOfDay()));
    }

    public static function hours(mixed $minutes): ?string
    {
        if ($minutes === null || $minutes === '' || ! is_numeric($minutes)) {
            return null;
        }

        return number_format(((float) $minutes) / 60, 1);
    }

    public static function comms(Opportunity $record): int
    {
        return (int) $record->email_count + (int) $record->meeting_count + $record->notes()->count();
    }

    private static function value(Opportunity $record, string $code): mixed
    {
        $value = $record->customFieldValues->first(fn ($v): bool => $v->customField?->code === $code);

        return $value?->customField ? $record->getCustomFieldValue($value->customField) : null;
    }

    /** A select field's chosen option, by its name. */
    private static function option(Opportunity $record, string $code): ?string
    {
        $value = $record->customFieldValues->first(fn ($v): bool => $v->customField?->code === $code);
        $chosen = $value?->customField ? $record->getCustomFieldValue($value->customField) : null;
        if ($chosen === null || $chosen === '') {
            return null;
        }
        $option = $value->customField->options->firstWhere('id', $chosen);

        return $option?->name ?? (is_string($chosen) ? $chosen : null);
    }
}
