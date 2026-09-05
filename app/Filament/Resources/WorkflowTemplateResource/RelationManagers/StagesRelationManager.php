<?php

namespace App\Filament\Resources\WorkflowTemplateResource\RelationManagers;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\Permission\Models\Role;

class StagesRelationManager extends RelationManager
{
    protected static string $relationship = 'stages';

    protected static ?string $title = 'Stages';

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->required()->placeholder('e.g. Senior Review'),
            TextInput::make('order')->numeric()->required()->helperText('Position in the sequence — lower runs first.'),
            TextInput::make('sla_hours')->numeric()->required()->default(48)->suffix('hours'),
            Select::make('requires_role_id')->label('Approver role (leave blank if none)')
                ->options(fn () => Role::pluck('name', 'id')),
            TextInput::make('icon')->placeholder('fa-gavel')->helperText('Font Awesome icon used in the web/mobile stepper.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('order')
            ->reorderable('order')
            ->columns([
                TextColumn::make('order')->label('#'),
                TextColumn::make('name'),
                TextColumn::make('sla_hours')->label('SLA')->suffix(' hrs'),
                TextColumn::make('requiredRole.name')->label('Approver')->placeholder('— none —')->badge(),
            ])
            ->headerActions([CreateAction::make()])
            ->actions([EditAction::make(), DeleteAction::make()]);
    }
}
