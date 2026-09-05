<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AppointmentResource\Pages;
use App\Models\Appointment;
use Filament\Resources\Resource;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Cross-file view of every appointment — what Front Desk / Paralegal use
 * to plan the day, distinct from the per-file history on FileCaseResource.
 */
class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Case Management';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('scheduled_at')->dateTime('d M Y, H:i')->sortable(),
                TextColumn::make('fileCase.case_no')->label('File')->fontFamily('mono'),
                TextColumn::make('client.name')->label('Client'),
                TextColumn::make('staff.name')->label('Meeting With')->placeholder('—'),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state) => str_replace('_', ' ', ucfirst($state))),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'completed' => 'success', 'scheduled' => 'warning', 'no_show' => 'danger', default => 'gray',
                }),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'scheduled' => 'Scheduled', 'completed' => 'Completed',
                    'no_show' => 'No Show', 'cancelled' => 'Cancelled',
                ]),
                SelectFilter::make('type')->options([
                    'document_submission' => 'Document Submission', 'discussion' => 'Discussion',
                    'clarification' => 'Legal Clarification', 'other' => 'Other',
                ]),
            ])
            ->actions([EditAction::make()])
            ->defaultSort('scheduled_at', 'asc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAppointments::route('/'),
        ];
    }
}
