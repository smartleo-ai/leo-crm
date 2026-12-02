<?php

declare(strict_types=1);

// Leo CRM (2 Dec 2026): the deals a company is on, on their own page, with New opportunity
// prefilled. Relaticle lists Activity, Tasks, Notes, Emails and Meetings there but not
// opportunities ("is that the idea not to have an opportunities option on the card?", Mike).
// Copied in at build and registered by brand/deals.sh.

namespace App\Filament\Resources\CompanyResource\RelationManagers;

use App\Filament\Components\Tables\RecordChipColumn;
use App\Filament\Concerns\CountsRelatedRecords;
use App\Filament\Concerns\LabelsRelationFromResource;
use App\Filament\Resources\OpportunityResource;
use App\Models\Opportunity;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\Column;
use Filament\Tables\Table;
use Relaticle\CustomFields\Facades\CustomFields;

final class OpportunitiesRelationManager extends RelationManager
{
    use CountsRelatedRecords;
    use LabelsRelationFromResource;

    protected static string $relationship = 'opportunities';

    protected static string|\BackedEnum|null $icon = 'lucide-circle-dollar-sign';

    /** The pipeline and every board's stage: only the one set on a deal shows a value. */
    private const array SHOWN = ['pipeline', 'stage', 'sales_stage', 'raise_stage', 'partner_stage', 'amount'];

    protected static function labelResource(): string
    {
        return OpportunityResource::class;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                CustomFields::form()->build()
                    ->columnSpanFull()
                    ->columns(1),
            ]);
    }

    public function table(Table $table): Table
    {
        $columns = CustomFields::table()->forModel(Opportunity::class)->only(self::SHOWN)->columns()
            ->map(fn (Column $column): Column => $column->toggleable(false))
            ->all();

        return $table
            ->recordTitleAttribute('name')
            ->columns([
                RecordChipColumn::make('name')->label(__('Name'))->searchable(),
                ...$columns,
            ])
            ->recordUrl(fn (Opportunity $record): string => OpportunityResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                CreateAction::make()->icon('lucide-plus')->size(Size::Small),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->url(fn (Opportunity $record): string => OpportunityResource::getUrl('view', ['record' => $record])),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ]);
    }
}
