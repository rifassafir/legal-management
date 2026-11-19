<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AppointmentResource\Pages;
use App\Filament\Support\ScopesToCurrentUser;
use App\Models\Appointment;
use App\Models\FileCase;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Cross-file view of every appointment — what Front Desk / Paralegal use
 * to plan the day, distinct from the per-file history on FileCaseResource.
 * Create/edit happen in a modal on the list page.
 */
class AppointmentResource extends Resource
{
    use ScopesToCurrentUser;

    protected static ?string $model = Appointment::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Case Management';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user?->isScoped()) {
            $query->whereHas('fileCase', fn (Builder $query) => $query->whereIn('branch_id', $user->scopedBranchIds()));
        }

        return $query;
    }

    /**
     * Shared by this resource's modal and the per-file Appointments tab
     * ($withFileSelect = false there, since the file is already known).
     */
    public static function formSchema(bool $withFileSelect = true): array
    {
        return array_values(array_filter([
            $withFileSelect ? Select::make('file_case_id')->label('File')
                ->relationship('fileCase', 'case_no', fn (Builder $query) => FileCaseResource::applyScope($query))
                ->getOptionLabelFromRecordUsing(fn (FileCase $record) => "{$record->case_no} — {$record->client?->name}")
                ->searchable(['case_no', 'property_address'])
                ->preload()
                ->required()
                ->live() : null,
            $withFileSelect ? Placeholder::make('file_context')->label('Client / Sourced By')
                ->content(function (Get $get) {
                    $file = FileCase::with('client')->find($get('file_case_id'));

                    return $file
                        ? ($file->client?->name ?? '—').' · sourced by '.($file->sourced_by ?: '—').($file->sourcing_channel ? " ({$file->sourcing_channel})" : '')
                        : 'Select a file';
                }) : null,
            Select::make('type')->options(Appointment::TYPES)->required()->default('document_submission'),
            TextInput::make('purpose')->label('Purpose')->maxLength(255)
                ->placeholder('e.g. Collect NOC from society, discuss title gap 1998–2004'),
            DateTimePicker::make('scheduled_at')->label('Date / Time')->required()->seconds(false)->native(false),
            Select::make('staff_id')->label('Assigned To (Meeting With)')
                ->options(fn () => TaskResource::assigneeOptions())->searchable(),
            Select::make('status')->options(Appointment::STATUSES)->default('scheduled')->required(),
            Textarea::make('documents_expected')->label('Documents Expected')
                ->placeholder('e.g. EC (30 yrs), Tax Receipt, Society NOC'),
            Textarea::make('documents_received')->label('Documents Actually Received')
                ->helperText('Only fill once the client has visited — partial drop-offs are normal and expected here.'),
            Textarea::make('notes')->columnSpanFull(),
        ]));
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema(static::formSchema());
    }

    /** Columns shared with the per-file Appointments tab. */
    public static function columns(bool $withFile = true): array
    {
        return array_values(array_filter([
            TextColumn::make('scheduled_at')->label('When')->dateTime('d M Y, H:i')->sortable()
                ->description(fn (Appointment $r) => $r->scheduled_at?->isFuture() ? $r->scheduled_at->diffForHumans() : null),
            $withFile ? TextColumn::make('fileCase.case_no')->label('File')->fontFamily('mono')
                ->url(fn (Appointment $r) => $r->fileCase ? FileCaseResource::getUrl('view', ['record' => $r->fileCase]) : null)
                ->color('primary')
                ->searchable()
                ->description(fn (Appointment $r) => $r->client?->name) : null,
            TextColumn::make('fileCase.sourced_by')->label('Sourced By')->placeholder('—')->wrap()
                ->searchable()
                ->description(fn (Appointment $r) => $r->fileCase?->sourcing_channel),
            TextColumn::make('type')->label('Purpose')->badge()
                ->formatStateUsing(fn (string $state) => Appointment::TYPES[$state] ?? $state)
                ->description(fn (Appointment $r) => $r->purpose)
                ->wrap(),
            TextColumn::make('staff.name')->label('Assigned To')->placeholder('Unassigned')->searchable()
                ->description(fn (Appointment $r) => $r->creator ? 'by '.$r->creator->name : null),
            TextColumn::make('status')->badge()
                ->formatStateUsing(fn (string $state) => Appointment::STATUSES[$state] ?? $state)
                ->color(fn (string $state) => match ($state) {
                    'completed' => 'success', 'scheduled' => 'warning', 'no_show' => 'danger', default => 'gray',
                }),
            TextColumn::make('documents_received')->label('Docs Received')->limit(40)->placeholder('— pending visit —')
                ->toggleable(isToggledHiddenByDefault: $withFile),
            TextColumn::make('updated_at')->label('Updated')->since()->toggleable(isToggledHiddenByDefault: true)
                ->description(fn (Appointment $r) => $r->updater ? 'by '.$r->updater->name : null),
        ]));
    }

    public static function rowActions(bool $withOpenFile = true): array
    {
        return array_values(array_filter([
            $withOpenFile ? Action::make('open_file')->label('Open File')->icon('heroicon-o-folder-open')->color('gray')
                ->url(fn (Appointment $r) => $r->fileCase ? FileCaseResource::getUrl('view', ['record' => $r->fileCase]) : null) : null,
            Action::make('mark_completed')->label('Mark Completed')->icon('heroicon-o-check')->color('success')
                ->visible(fn (Appointment $r) => $r->status === 'scheduled')
                ->form([
                    Textarea::make('documents_received')->label('Documents actually received'),
                ])
                ->fillForm(fn (Appointment $r) => ['documents_received' => $r->documents_received])
                ->action(function (Appointment $r, array $data) {
                    $r->update(['status' => 'completed', 'documents_received' => $data['documents_received']]);
                    Notification::make()->title('Appointment marked completed')->success()->send();
                }),
            EditAction::make()->modalWidth('3xl'),
            ActionGroup::make([
                DeleteAction::make(),
            ]),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(static::columns())
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fileCase', 'client', 'staff', 'creator', 'updater']))
            ->filters([
                Filter::make('mine')->label('Assigned to me')->toggle()
                    ->query(fn (Builder $query) => $query->where('staff_id', auth()->id())),
                Filter::make('upcoming')->label('Upcoming only')->toggle()
                    ->query(fn (Builder $query) => $query->where('scheduled_at', '>=', now()->startOfDay())),
                SelectFilter::make('status')->options(Appointment::STATUSES),
                SelectFilter::make('type')->label('Purpose')->options(Appointment::TYPES),
            ])
            ->actions(static::rowActions())
            ->emptyStateDescription(new HtmlString('Book an appointment with <strong>New appointment</strong>, or from a file\'s Appointments tab.'))
            ->defaultSort('scheduled_at', 'asc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAppointments::route('/'),
        ];
    }
}
