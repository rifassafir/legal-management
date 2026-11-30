<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TaskResource\Pages;
use App\Models\FileCase;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowStage;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Section as FormSection;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists\Components\Actions as InfolistActions;
use Filament\Infolists\Components\Actions\Action as InfolistAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-circle';

    protected static ?string $navigationGroup = 'Case Management';

    protected static ?string $recordTitleAttribute = 'title';

    /**
     * Assigners see the team's tasks (branch-limited if they're a scoped
     * sub-admin); everyone else only sees tasks assigned to or created by them.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->canAssignTasks()) {
            return $query->where(fn (Builder $q) => $q->where('assignee_id', $user->id)->orWhere('created_by', $user->id));
        }

        if ($user->isScoped()) {
            $branches = $user->scopedBranchIds();

            return $query->where(fn (Builder $q) => $q
                ->whereHas('fileCase', fn (Builder $f) => $f->whereIn('branch_id', $branches))
                ->orWhereHas('assignee', fn (Builder $u) => $u->whereIn('branch_id', $branches))
                ->orWhere('assignee_id', $user->id)
                ->orWhere('created_by', $user->id));
        }

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Task::where('assignee_id', auth()->id())->open()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Open tasks assigned to you';
    }

    /** Active staff a task may be assigned to (branch-limited for scoped sub-admins). */
    public static function assigneeOptions(): array
    {
        $user = auth()->user();

        return User::staff()
            ->where('status', 'active')
            ->when($user?->isScoped(), fn (Builder $q) => $q->whereIn('branch_id', $user->scopedBranchIds()))
            ->orderBy('name')
            ->with('roles')
            ->get()
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name.' — '.str_replace('_', ' ', $u->roles->first()?->name ?? '')])
            ->all();
    }

    public static function form(Form $form): Form
    {
        $canAssign = fn () => auth()->user()->canAssignTasks();

        return $form->schema([
            FormSection::make()->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),

                Select::make('file_case_id')->label('Linked File')
                    ->relationship('fileCase', 'case_no', fn (Builder $query) => FileCaseResource::applyScope($query))
                    ->getOptionLabelFromRecordUsing(fn (FileCase $record) => "{$record->case_no} — {$record->client?->name}")
                    ->searchable(['case_no', 'property_address'])
                    ->preload()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set(
                        'workflow_stage_id',
                        $state ? FileCase::whereKey($state)->value('current_stage_id') : null,
                    )),

                Select::make('workflow_stage_id')->label('Workflow Stage')
                    ->options(function (Get $get) {
                        $file = FileCase::find($get('file_case_id'));

                        return $file
                            ? WorkflowStage::where('workflow_template_id', $file->workflow_template_id)->orderBy('order')->pluck('name', 'id')
                            : [];
                    })
                    ->helperText('The stage of the file this task belongs to. Defaults to the file\'s current stage.')
                    ->disabled(fn (Get $get) => blank($get('file_case_id'))),

                Select::make('assignee_id')->label('Assigned To')
                    ->options(fn () => static::assigneeOptions())
                    ->searchable()
                    ->required()
                    ->default(fn () => auth()->id())
                    // Non-assigners always own their own tasks; the server
                    // side enforces this too (CreateTask / EditTask).
                    ->disabled(fn () => ! $canAssign())
                    ->helperText(fn () => $canAssign()
                        ? 'Every task must be owned by one person.'
                        : 'Tasks you create are assigned to you. Ask a manager to reassign.'),

                DatePicker::make('due_date')->native(false)->minDate(fn (string $operation) => $operation === 'create' ? today() : null),
                Select::make('priority')->options(Task::PRIORITIES)->default('Medium')->required(),
                Select::make('status')->options(Task::STATUSES)->default('Pending')->required(),
                Textarea::make('notes')->columnSpanFull()->rows(3),
            ]),
        ]);
    }

    /** The task detail view — used both by the row-click popup and the full task page. */
    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            InfolistActions::make([
                InfolistAction::make('open_file')->label('Open File')->icon('heroicon-o-folder-open')
                    ->url(fn (Task $record) => $record->fileCase ? FileCaseResource::getUrl('view', ['record' => $record->fileCase]) : null)
                    ->visible(fn (Task $record) => $record->fileCase !== null),
                InfolistAction::make('open_task')->label('Open Task Page')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Task $record) => static::getUrl('view', ['record' => $record])),
            ])->columnSpanFull(),

            Section::make('Task')->columns(3)->schema([
                TextEntry::make('title')->columnSpanFull()->weight('bold'),
                TextEntry::make('status')->badge()->color(fn (string $state) => static::statusColor($state)),
                TextEntry::make('priority')->badge()->color(fn (string $state) => static::priorityColor($state)),
                TextEntry::make('due_date')->date('d M Y')->placeholder('No due date')
                    ->color(fn (Task $record) => $record->isOverdue() ? 'danger' : null)
                    ->helperText(fn (Task $record) => $record->isOverdue() ? 'Overdue by '.$record->due_date->diffInDays(today()).' day(s)' : null),
                TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
            ]),

            Section::make('Current Stage')->columns(3)->schema([
                TextEntry::make('fileCase.case_no')->label('File')->fontFamily('mono')->placeholder('Not linked to a file')
                    ->url(fn (Task $record) => $record->fileCase ? FileCaseResource::getUrl('view', ['record' => $record->fileCase]) : null),
                TextEntry::make('stage.name')->label('Task Stage')->badge()->color('gray')->placeholder('—'),
                TextEntry::make('fileCase.currentStage.name')->label('File Is Now At')->badge()->color('warning')->placeholder('—'),
                TextEntry::make('fileCase.client.name')->label('Client')->placeholder('—'),
                TextEntry::make('fileCase.status')->label('File Status')->placeholder('—'),
                TextEntry::make('fileCase.property_address')->label('Property')->placeholder('—'),
                TextEntry::make('fileCase.caseWorker.name')->label('Case Worker (POC)')->placeholder('Not assigned')
                    ->helperText(fn (Task $record) => $record->fileCase?->caseWorker?->phone),
            ]),

            Section::make('Assignment')->columns(3)->schema([
                TextEntry::make('assignee.name')->label('Assigned To')->placeholder('Unassigned')->weight('bold'),
                TextEntry::make('assigner.name')->label('Assigned By')->placeholder('—'),
                TextEntry::make('assigned_at')->label('Assigned At')->dateTime('d M Y, H:i')->placeholder('—'),
                TextEntry::make('started_at')->label('Started')->dateTime('d M Y, H:i')->placeholder('Not started'),
                TextEntry::make('completed_at')->label('Completed')->dateTime('d M Y, H:i')->placeholder('—')
                    ->helperText(fn (Task $record) => $record->completer ? 'by '.$record->completer->name : null),
                TextEntry::make('turnaround')->label('Turnaround')
                    ->state(fn (Task $record) => $record->turnaroundHours() !== null ? $record->turnaroundHours().' hrs' : '—'),
                TextEntry::make('creator.name')->label('Created By')->placeholder('—')
                    ->helperText(fn (Task $record) => $record->created_at?->format('d M Y, H:i')),
                TextEntry::make('updater.name')->label('Last Updated By')->placeholder('—')
                    ->helperText(fn (Task $record) => $record->updated_at?->format('d M Y, H:i')),
            ]),

            Section::make('Time tracking')->columns(3)->schema([
                TextEntry::make('active_time')->label('Active time')->weight('bold')
                    ->state(fn (Task $record) => \App\Models\TaskTimeEntry::human($record->activeSeconds()))
                    ->helperText(fn (Task $record) => $record->status === 'In Progress' ? '● Timer running' : null),
                TextEntry::make('paused_time')->label('Paused / idle')
                    ->state(fn (Task $record) => \App\Models\TaskTimeEntry::human($record->pausedSeconds()))
                    ->helperText('Not counted as work'),
                TextEntry::make('sessions_count')->label('Work sessions')
                    ->state(fn (Task $record) => $record->timeEntries()->count()),
                RepeatableEntry::make('timeEntries')->label('Sessions')->columnSpanFull()->contained(false)->columns(4)
                    ->placeholder('Not started yet.')
                    ->schema([
                        TextEntry::make('user.name')->label('Worked by'),
                        TextEntry::make('started_at')->label('From')->dateTime('d M, H:i'),
                        TextEntry::make('ended_at')->label('To')->dateTime('d M, H:i')->placeholder('running…'),
                        TextEntry::make('duration')->label('Duration')
                            ->state(fn (\App\Models\TaskTimeEntry $record) => \App\Models\TaskTimeEntry::human($record->seconds()))
                            ->helperText(fn (\App\Models\TaskTimeEntry $record) => \App\Models\TaskTimeEntry::END_REASONS[$record->end_reason] ?? null),
                    ]),
            ]),

            Section::make('Assignment History')->collapsible()->schema([
                RepeatableEntry::make('assignments')->hiddenLabel()->contained(false)->columns(4)
                    ->placeholder('No assignment history.')
                    ->schema([
                        TextEntry::make('created_at')->label('When')->dateTime('d M Y, H:i'),
                        TextEntry::make('fromUser.name')->label('From')->placeholder('—'),
                        TextEntry::make('toUser.name')->label('To')->placeholder('Unassigned'),
                        TextEntry::make('assigner.name')->label('Assigned By')->placeholder('System')
                            ->helperText(fn ($record) => $record->note),
                    ]),
            ]),

            Section::make('Activity Log')->collapsible()->collapsed()->schema([
                ViewEntry::make('audit')->hiddenLabel()->view('filament.infolists.audit-trail', ['source' => 'subject']),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return static::configureTaskTable($table, showFile: true)
            ->filters([
                SelectFilter::make('assignee_id')->label('Assigned To')
                    ->options(fn () => static::assigneeOptions())->searchable()
                    ->visible(fn () => auth()->user()->canAssignTasks()),
                SelectFilter::make('priority')->options(Task::PRIORITIES),
            ])
            ->headerActions([]);
    }

    /** Shared by the Tasks page, the file's Tasks tab and the dashboard "My Tasks" widget. */
    public static function configureTaskTable(Table $table, bool $showFile = true, bool $withEditActions = true): Table
    {
        return $table
            ->columns(array_values(array_filter([
                TextColumn::make('title')->searchable()->wrap()->weight('medium')
                    ->description(fn (Task $record) => $record->stage?->name),
                $showFile ? TextColumn::make('fileCase.case_no')->label('File')->fontFamily('mono')->placeholder('—')
                    ->color('primary')
                    ->url(fn (Task $record) => $record->fileCase ? FileCaseResource::getUrl('view', ['record' => $record->fileCase]) : null)
                    // File no. or client / party name
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('fileCase', fn (Builder $f) => $f
                        ->where('case_no', 'like', "%{$search}%")
                        ->orWhereHas('client', fn (Builder $c) => $c->where('name', 'like', "%{$search}%"))))
                    ->description(fn (Task $record) => $record->fileCase?->client?->name) : null,
                TextColumn::make('assignee.name')->label('Assigned To')->placeholder('Unassigned')
                    ->searchable()
                    ->description(fn (Task $record) => $record->assigner ? 'by '.$record->assigner->name : null),
                TextColumn::make('status')->badge()->color(fn (string $state) => static::statusColor($state)),
                TextColumn::make('priority')->badge()->color(fn (string $state) => static::priorityColor($state)),
                TextColumn::make('time_spent')->label('Time')
                    ->state(fn (Task $record) => \App\Models\TaskTimeEntry::human($record->timeEntries->sum(fn ($e) => $e->seconds())))
                    ->description(fn (Task $record) => $record->status === 'In Progress' ? '● running' : null)
                    ->color(fn (Task $record) => $record->status === 'In Progress' ? 'warning' : null),
                TextColumn::make('due_date')->date('d M Y')->sortable()->placeholder('—')
                    ->color(fn (Task $record) => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (Task $record) => $record->isOverdue() ? 'Overdue' : null),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable()->toggleable(isToggledHiddenByDefault: true)
                    ->description(fn (Task $record) => $record->updater ? 'by '.$record->updater->name : null),
            ])))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fileCase.client', 'stage', 'assignee', 'assigner', 'updater', 'timeEntries']))
            // Clicking a row opens the details popup rather than navigating away.
            ->recordUrl(null)
            ->recordAction('details')
            ->actions(array_values(array_filter([
                // Quick workflow actions as compact icons; Edit / Delete
                // stay visible as labelled actions.
                static::detailsAction()->iconButton()->tooltip('Details'),
                static::startAction()->iconButton()->tooltip(fn (Task $record) => $record->status === 'Paused' ? 'Resume' : 'Start'),
                static::pauseAction()->iconButton()->tooltip('Pause'),
                static::completeAction()->iconButton()->tooltip('Mark complete'),
                $withEditActions ? static::reassignAction()->iconButton()->tooltip('Reassign') : null,
                $withEditActions ? EditAction::make() : null,
                $withEditActions ? DeleteAction::make() : null,
            ])))
            ->defaultSort('due_date', 'asc');
    }

    public static function detailsAction(): Action
    {
        return Action::make('details')
            ->label('Details')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->slideOver()
            ->modalWidth('3xl')
            ->modalHeading(fn (Task $record) => $record->title)
            ->modalDescription(fn (Task $record) => $record->fileCase ? 'File '.$record->fileCase->case_no : null)
            ->infolist(fn (Infolist $infolist) => static::infolist($infolist))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    /**
     * Start (Pending) / Resume (Paused). If the assignee already has another
     * task running, the confirmation says it will be paused — one timer per
     * person, so urgent work never bleeds into the task you left.
     */
    public static function startAction(): Action
    {
        $running = fn (Task $record) => $record->assignee_id
            ? \App\Models\TaskTimeEntry::where('user_id', $record->assignee_id)->whereNull('ended_at')
                ->where('task_id', '!=', $record->id)->with('task')->first()
            : null;

        return Action::make('start')
            ->label(fn (Task $record) => $record->status === 'Paused' ? 'Resume' : 'Start')
            ->icon('heroicon-o-play')
            ->color('warning')
            ->visible(fn (Task $record) => in_array($record->status, ['Pending', 'Paused'], true) && $record->canBeWorkedBy(auth()->user()))
            ->requiresConfirmation(fn (Task $record) => $running($record) !== null)
            ->modalHeading(fn (Task $record) => ($record->status === 'Paused' ? 'Resume' : 'Start').' this task?')
            ->modalDescription(function (Task $record) use ($running) {
                $other = $running($record);

                return $other
                    ? "\"{$other->task?->title}\" is running (".\App\Models\TaskTimeEntry::human($other->seconds()).' this session). It will be paused so its time stops counting.'
                    : null;
            })
            ->action(function (Task $record) {
                $resuming = $record->status === 'Paused';
                $record->update(['status' => 'In Progress']);
                Notification::make()->title($resuming ? 'Task resumed — timer running' : 'Task started — timer running')->success()->send();
            });
    }

    public static function pauseAction(): Action
    {
        return Action::make('pause')
            ->label('Pause')
            ->icon('heroicon-o-pause')
            ->color('gray')
            ->visible(fn (Task $record) => $record->status === 'In Progress' && $record->canBeWorkedBy(auth()->user()))
            ->action(function (Task $record) {
                $record->update(['status' => 'Paused']);
                Notification::make()->title('Task paused — timer stopped')
                    ->body('Worked so far: '.\App\Models\TaskTimeEntry::human($record->activeSeconds()))->success()->send();
            });
    }

    public static function completeAction(): Action
    {
        return Action::make('complete')
            ->label('Complete')
            ->icon('heroicon-o-check')
            ->color('success')
            ->visible(fn (Task $record) => $record->status !== 'Completed' && $record->canBeWorkedBy(auth()->user()))
            ->modalHeading('Mark task complete')
            ->form([
                Textarea::make('completion_note')->label('Completion note (optional)')->rows(2),
            ])
            ->action(function (Task $record, array $data) {
                $record->update(['status' => 'Completed']);

                if (filled($data['completion_note'] ?? null)) {
                    activity('task')->performedOn($record)->causedBy(auth()->user())
                        ->event('completed')
                        ->withProperties(['note' => $data['completion_note']])
                        ->log('Completion note');
                }

                Notification::make()->title('Task completed')->success()->send();
            });
    }

    public static function reassignAction(): Action
    {
        return Action::make('reassign')
            ->label('Reassign')
            ->icon('heroicon-o-arrows-right-left')
            ->visible(fn (Task $record) => auth()->user()->can('reassign', $record))
            ->fillForm(fn (Task $record) => ['assignee_id' => $record->assignee_id])
            ->form([
                Select::make('assignee_id')->label('Assign To')->options(fn () => static::assigneeOptions())
                    ->searchable()->required(),
                TextInput::make('note')->label('Reason / handover note')->maxLength(255),
            ])
            ->action(function (Task $record, array $data) {
                if ((int) $data['assignee_id'] === $record->assignee_id) {
                    Notification::make()->title('Already assigned to that person')->warning()->send();

                    return;
                }

                $record->assignmentNote = $data['note'] ?? null;
                $record->update(['assignee_id' => $data['assignee_id']]);

                Notification::make()->title('Task reassigned to '.$record->fresh()->assignee->name)->success()->send();
            });
    }

    public static function statusColor(string $state): string
    {
        return match ($state) {
            'Completed' => 'success', 'In Progress' => 'warning', 'Paused' => 'info', default => 'gray',
        };
    }

    public static function priorityColor(string $state): string
    {
        return match ($state) {
            'High' => 'danger', 'Medium' => 'warning', default => 'success',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTasks::route('/'),
            'create' => Pages\CreateTask::route('/create'),
            'view' => Pages\ViewTask::route('/{record}'),
            'edit' => Pages\EditTask::route('/{record}/edit'),
        ];
    }
}
