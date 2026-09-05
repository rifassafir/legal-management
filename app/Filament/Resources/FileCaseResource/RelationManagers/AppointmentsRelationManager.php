<?php

namespace App\Filament\Resources\FileCaseResource\RelationManagers;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Directly models the client narrative: "an appointment is given for
 * another day... multiple appointments are given" — every visit, partial
 * document drop-off, or clarification discussion for this file is its own
 * row here, not overwritten like a single "next appointment" field would be.
 */
class AppointmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'appointments';

    protected static ?string $title = 'Appointment History';

    public function form(Form $form): Form
    {
        return $form->schema([
            Select::make('type')->options([
                'document_submission' => 'Document Submission',
                'discussion' => 'Discussion',
                'clarification' => 'Legal Clarification',
                'other' => 'Other',
            ])->required(),
            DateTimePicker::make('scheduled_at')->required(),
            Select::make('staff_id')->label('Meeting With')->relationship('staff', 'name')->searchable(),
            Select::make('status')->options([
                'scheduled' => 'Scheduled', 'completed' => 'Completed',
                'no_show' => 'No Show', 'cancelled' => 'Cancelled',
            ])->default('scheduled')->required(),
            Textarea::make('documents_expected')->label('Documents Expected')
                ->placeholder('e.g. EC (30 yrs), Tax Receipt, Society NOC'),
            Textarea::make('documents_received')->label('Documents Actually Received')
                ->helperText('Only fill once the client has visited — partial drop-offs are normal and expected here.'),
            Textarea::make('notes')->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('scheduled_at')
            ->columns([
                TextColumn::make('scheduled_at')->dateTime('d M Y, H:i')->label('Date/Time')->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state) => str_replace('_', ' ', ucfirst($state))),
                TextColumn::make('staff.name')->label('Meeting With')->placeholder('—'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'completed' => 'success', 'scheduled' => 'warning', 'no_show' => 'danger', default => 'gray',
                }),
                TextColumn::make('documents_received')->limit(40)->placeholder('— pending visit —'),
            ])
            ->headerActions([CreateAction::make()->mutateFormDataUsing(function (array $data) {
                $data['created_by'] = auth()->id();
                $data['client_id'] = $this->getOwnerRecord()->client_id;

                return $data;
            })])
            ->actions([EditAction::make()])
            ->defaultSort('scheduled_at', 'desc');
    }
}
