<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WorkflowTemplateResource\Pages;
use App\Filament\Resources\WorkflowTemplateResource\RelationManagers\StagesRelationManager;
use App\Models\WorkflowTemplate;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The "Workflow Builder" — lets a Super Admin define a brand-new case
 * lifecycle (any number of stages, any approver role per gate) entirely
 * from the UI. This is what makes the approval engine dynamic rather than
 * the reference prototype's hardcoded 6-stage chain.
 */
class WorkflowTemplateResource extends Resource
{
    protected static ?string $model = WorkflowTemplate::class;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationGroup = 'Workflow Builder';

    protected static ?string $navigationLabel = 'Workflow Templates';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->required()->placeholder('e.g. Standard Residential Legal Opinion'),
            TextInput::make('case_type')->placeholder('Residential / Apartment / Agricultural / Commercial'),
            Toggle::make('is_active')->default(true),
            Toggle::make('is_default'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('case_type')->badge(),
                TextColumn::make('stages_count')->counts('stages')->label('Stages'),
                TextColumn::make('file_cases_count')->counts('fileCases')->label('Files'),
                IconColumn::make('is_active')->boolean(),
                IconColumn::make('is_default')->boolean()->label('Default'),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (WorkflowTemplate $record): bool => $record->isInUse())
                    ->tooltip(fn (WorkflowTemplate $record): ?string => $record->isInUse()
                        ? 'Used by file cases — deactivate instead of deleting'
                        : null),
            ]);
    }

    public static function getRelations(): array
    {
        return [StagesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWorkflowTemplates::route('/'),
            'create' => Pages\CreateWorkflowTemplate::route('/create'),
            'edit' => Pages\EditWorkflowTemplate::route('/{record}/edit'),
        ];
    }
}
