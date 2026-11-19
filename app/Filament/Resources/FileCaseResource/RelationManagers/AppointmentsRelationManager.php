<?php

namespace App\Filament\Resources\FileCaseResource\RelationManagers;

use App\Filament\Resources\AppointmentResource;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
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

    protected static ?string $icon = 'heroicon-o-calendar-days';

    public function form(Form $form): Form
    {
        return $form->columns(2)->schema(AppointmentResource::formSchema(withFileSelect: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('scheduled_at')
            ->columns(AppointmentResource::columns(withFile: false))
            ->modifyQueryUsing(fn ($query) => $query->with(['fileCase', 'staff', 'creator', 'updater']))
            ->headerActions([CreateAction::make()->modalWidth('3xl')->mutateFormDataUsing(function (array $data) {
                $data['created_by'] = auth()->id();
                $data['client_id'] = $this->getOwnerRecord()->client_id;

                return $data;
            })])
            ->actions(AppointmentResource::rowActions(withOpenFile: false))
            ->defaultSort('scheduled_at', 'desc');
    }

    /** Allow booking/editing straight from the file's View page, not only its Edit page. */
    public function isReadOnly(): bool
    {
        return false;
    }
}
