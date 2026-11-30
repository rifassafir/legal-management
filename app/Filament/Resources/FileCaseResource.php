<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FileCaseResource\Pages;
use App\Filament\Resources\FileCaseResource\RelationManagers\ApprovalsRelationManager;
use App\Filament\Resources\FileCaseResource\RelationManagers\AppointmentsRelationManager;
use App\Filament\Resources\FileCaseResource\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\FileCaseResource\RelationManagers\StageHistoryRelationManager;
use App\Filament\Resources\FileCaseResource\RelationManagers\TasksRelationManager;
use App\Filament\Support\ScopesToCurrentUser;
use App\Models\FileCase;
use App\Models\User;
use App\Models\WorkflowTransition;
use App\Services\WorkflowEngine;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Wizard;
use Filament\Forms\Components\Wizard\Step;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class FileCaseResource extends Resource
{
    use ScopesToCurrentUser;

    protected static ?string $model = FileCase::class;

    protected static ?string $navigationIcon = 'heroicon-o-folder-open';

    protected static ?string $navigationGroup = 'Case Management';

    protected static ?string $navigationLabel = 'File Registry';

    protected static ?string $recordTitleAttribute = 'case_no';

    public static function getEloquentQuery(): Builder
    {
        return static::scopeQueryToCurrentUser(parent::getEloquentQuery());
    }

    /** Public entry to the branch scoping used by this resource (for other resources' selects). */
    public static function applyScope(Builder $query): Builder
    {
        return static::scopeQueryToCurrentUser($query);
    }

    /** Top-bar global search covers the same fields as the registry search box. */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'case_no', 'property_address', 'district', 'property_type', 'loan_type', 'sourced_by',
            'client.name', 'client.phone', 'client.email', 'advocate.name', 'paralegal.name', 'caseWorker.name',
            'template.name', 'sourcing_channel',
        ];
    }

    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return array_filter([
            'Client' => $record->client?->name,
            'Property' => $record->property_address,
            'Stage' => $record->currentStage?->name,
        ]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::getEloquentQuery()->with(['client', 'currentStage']);
    }

    /**
     * One search box, every field people actually search by: case no.,
     * property (address/district/pincode/type), assigned personnel
     * (advocate, paralegal, front desk, sourced-by), file type (workflow
     * template, loan type), client (name/phone/email) and current stage.
     * Multi-word queries must match every word, so "Priya Hitech" finds
     * Priya's file in Hitech City.
     */
    public static function applyRegistrySearch(Builder $query, string $search): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return $query->where(function (Builder $q) use ($like) {
            foreach ([
                'case_no', 'property_address', 'district', 'pincode', 'property_type', 'loan_type',
                'bank_name', 'sourced_by', 'sourcing_channel', 'status',
            ] as $column) {
                $q->orWhere($column, 'like', $like);
            }

            $q->orWhereHas('client', fn (Builder $c) => $c->where('name', 'like', $like)
                ->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like))
                ->orWhereHas('advocate', fn (Builder $u) => $u->where('name', 'like', $like))
                ->orWhereHas('paralegal', fn (Builder $u) => $u->where('name', 'like', $like))
                ->orWhereHas('caseWorker', fn (Builder $u) => $u->where('name', 'like', $like))
                ->orWhereHas('frontDeskUser', fn (Builder $u) => $u->where('name', 'like', $like))
                ->orWhereHas('template', fn (Builder $t) => $t->where('name', 'like', $like)->orWhere('case_type', 'like', $like))
                ->orWhereHas('currentStage', fn (Builder $st) => $st->where('name', 'like', $like));
        });
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Case Details')->columns(2)->schema([
                TextInput::make('case_no')->label('Case No.')->disabled()->dehydrated(false)
                    ->placeholder('Auto-generated on save'),
                // Pick an existing client, or add one on the spot with "+"
                // (no trip to the Clients page). Search covers name, phone
                // and email; labels show the phone to tell namesakes apart.
                Select::make('client_id')->label('Client')
                    ->relationship('client', 'name', fn (Builder $query) => ClientResource::applyScope($query))
                    ->getOptionLabelFromRecordUsing(fn (\App\Models\Client $record) => $record->name.($record->phone ? " — {$record->phone}" : ''))
                    ->searchable(['name', 'phone', 'email'])
                    ->preload()
                    ->required()
                    ->createOptionForm(fn () => ClientResource::formSchema())
                    ->createOptionModalHeading('New client')
                    ->createOptionAction(fn (\Filament\Forms\Components\Actions\Action $action) => $action
                        ->label('Add new client')->tooltip('Add new client')->modalWidth('2xl')
                        ->visible(fn () => auth()->user()->hasEffectivePermission('clients.manage')))
                    ->createOptionUsing(fn (array $data) => \App\Models\Client::create($data)->getKey())
                    ->editOptionForm(fn () => ClientResource::formSchema())
                    ->editOptionAction(fn (\Filament\Forms\Components\Actions\Action $action) => $action
                        ->tooltip('Edit client details')->modalWidth('2xl')
                        ->visible(fn () => auth()->user()->hasEffectivePermission('clients.manage')))
                    ->helperText(fn () => auth()->user()->hasEffectivePermission('clients.manage')
                        ? 'Not in the list? Use + to add the client here.'
                        : null),
                Select::make('workflow_template_id')
                    ->relationship('template', 'name', fn (Builder $query, string $operation) => $operation === 'create'
                        ? $query->where('is_active', true)
                        : $query)
                    ->label('Workflow Template')->required()
                    ->default(fn () => \App\Models\WorkflowTemplate::where('is_default', true)->value('id'))
                    // Changing the template after creation would leave the
                    // file on a stage that belongs to a different workflow.
                    ->disabledOn('edit')
                    ->helperText(fn (string $operation) => $operation === 'edit'
                        ? 'Fixed once the file is created — its stage history belongs to this workflow.'
                        : 'Determines the steps (stages) this file will go through.'),
                Select::make('property_type')->options([
                    'Apartment' => 'Apartment', 'Residential' => 'Residential',
                    'Agricultural' => 'Agricultural', 'Commercial' => 'Commercial',
                ])->required(),
                Select::make('loan_type')->label('Loan Type')
                    ->placeholder('Not applicable')
                    ->helperText('Leave blank if the file does not involve a loan (e.g. sale deed registration).')
                    ->options([
                    'Housing Loan' => 'Housing Loan',
                    'Purchase Loan' => 'Purchase Loan',
                    'Mortgage Loan' => 'Mortgage Loan',
                    'Loan Against Property' => 'Loan Against Property',
                    'Top-up Loan' => 'Top-up Loan',
                    'Takeover Loan' => 'Takeover Loan',
                    'Supplementary Legal Opinion' => 'Supplementary Legal Opinion',
                ]),
                // Sourcing: free text, but suggests values already used so the
                // same person/channel is spelt the same way every time.
                TextInput::make('sourcing_channel')->label('Sourcing Channel')
                    ->placeholder('e.g. Bank DSA, Walk-in, Branch Referral')
                    ->datalist(fn () => static::sourcingSuggestions('sourcing_channel', ['Bank DSA', 'Walk-in', 'Branch Referral'])),
                TextInput::make('sourced_by')->label('Sourced By (person)')->placeholder('Agent / bank officer name')
                    ->datalist(fn () => static::sourcingSuggestions('sourced_by')),
                TextInput::make('property_address')->columnSpanFull(),
                TextInput::make('district'),
                TextInput::make('pincode')->maxLength(10),
                TextInput::make('bank_name'),
                TextInput::make('loan_amount')->numeric()->minValue(0)->prefix('₹'),
                Select::make('priority')->options(['Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High'])->default('Medium'),
                static::staffSelect('advocate_id', 'Advocate', 'advocate'),
                static::staffSelect('paralegal_id', 'Paralegal', 'paralegal'),
                static::caseWorkerSelect(),
                Textarea::make('notes')->columnSpanFull(),
            ]),
        ]);
    }

    /**
     * Advocate / paralegal picker: only active people with that role can be
     * chosen (checked server-side too). On edit, whoever is already on the
     * file stays valid even if since suspended, so unrelated edits still save.
     */
    protected static function staffSelect(string $field, string $label, string $role): Select
    {
        $eligible = fn (?FileCase $record) => User::role($role)
            ->where(fn (Builder $q) => $q->where('status', 'active')
                ->when($record?->{$field}, fn (Builder $q, $current) => $q->orWhere('users.id', $current)));

        return Select::make($field)->label($label)
            ->options(fn (?FileCase $record) => $eligible($record)->orderBy('name')->pluck('name', 'id'))
            ->searchable()
            ->in(fn (?FileCase $record) => $eligible($record)->pluck('users.id')->all());
    }

    /** Distinct values already used, for consistent spelling (plus optional defaults). */
    public static function sourcingSuggestions(string $column, array $defaults = []): array
    {
        $used = FileCase::whereNotNull($column)->where($column, '!=', '')->distinct()->orderBy($column)->pluck($column)->all();
        $all = array_values(array_unique(array_merge($defaults, $used)));

        return array_combine($all, $all);
    }

    /** Who may change a file's case worker after creation. */
    public static function canReassignCaseWorker(): bool
    {
        return auth()->user()?->hasEffectivePermission('staff.manage') ?? false;
    }

    /** Active staff who can own files, labelled with role and phone. */
    public static function caseWorkerOptions(?FileCase $record = null): array
    {
        $user = auth()->user();

        return User::staff()
            ->where(fn (Builder $q) => $q->where('status', 'active')
                ->when($record?->case_worker_id, fn (Builder $q, $id) => $q->orWhere('users.id', $id)))
            ->when($user?->isScoped(), fn (Builder $q) => $q->whereIn('branch_id', $user->scopedBranchIds()))
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name
                .' — '.str_replace('_', ' ', $u->roles->first()?->name ?? '')
                .($u->phone ? ' · '.$u->phone : ' · no phone')])
            ->all();
    }

    /**
     * Case Worker: owns the file and is the client's immediate point of
     * contact (shown on the pending-documents PDF). Required for new files;
     * after creation only staff managers can change it (logged + notified).
     */
    protected static function caseWorkerSelect(): Select
    {
        return Select::make('case_worker_id')->label('Case Worker (owner & client POC)')
            ->options(fn (?FileCase $record) => static::caseWorkerOptions($record))
            ->in(fn (?FileCase $record) => array_keys(static::caseWorkerOptions($record)))
            ->searchable()
            ->required(fn (string $operation) => $operation === 'create')
            ->default(fn () => auth()->user()->hasRole('case_worker') ? auth()->id() : null)
            ->disabled(fn (string $operation) => $operation === 'edit' && ! static::canReassignCaseWorker())
            ->live()
            ->helperText(function (?string $state, string $operation) {
                $phone = $state ? User::whereKey($state)->value('phone') : null;

                return match (true) {
                    $state && ! $phone => '⚠ This person has no phone number — add one under Staff & Admins; it is printed on client documents.',
                    $operation === 'edit' && ! static::canReassignCaseWorker() => 'Only a manager can change the case worker.',
                    default => 'Owns the file; clients are told to contact them first.',
                };
            });
    }

    protected static function caseWorkerForm(): array
    {
        return [
            Select::make('case_worker_id')->label('New case worker')
                ->options(fn () => static::caseWorkerOptions())->searchable()->required(),
            TextInput::make('reason')->label('Reason (kept in the audit trail)')->maxLength(255),
        ];
    }

    public static function changeCaseWorkerAction(): Action
    {
        return Action::make('change_case_worker')->label('Case worker')->icon('heroicon-o-user-circle')->color('gray')
            ->iconButton()->tooltip('Change case worker')
            ->visible(fn () => static::canReassignCaseWorker())
            ->fillForm(fn (FileCase $record) => ['case_worker_id' => $record->case_worker_id])
            ->form(static::caseWorkerForm())
            ->action(function (FileCase $record, array $data) {
                static::reassignCaseWorker(collect([$record]), (int) $data['case_worker_id'], $data['reason'] ?? null);
                Notification::make()->title('Case worker updated')->success()->send();
            });
    }

    /** Hand a whole caseload to someone else, e.g. when a case worker leaves. */
    public static function changeCaseWorkerBulkAction(): \Filament\Tables\Actions\BulkAction
    {
        return \Filament\Tables\Actions\BulkAction::make('bulk_change_case_worker')->label('Change case worker')
            ->icon('heroicon-o-user-circle')
            ->visible(fn () => static::canReassignCaseWorker())
            ->form(static::caseWorkerForm())
            ->deselectRecordsAfterCompletion()
            ->action(function (\Illuminate\Database\Eloquent\Collection $records, array $data) {
                $changed = static::reassignCaseWorker($records, (int) $data['case_worker_id'], $data['reason'] ?? null);
                Notification::make()->title("Case worker changed on {$changed} file(s)")->success()->send();
            });
    }

    protected static function reassignCaseWorker(\Illuminate\Support\Collection $files, int $userId, ?string $reason): int
    {
        $changed = 0;
        foreach ($files as $file) {
            if ($file->case_worker_id === $userId) {
                continue;
            }
            $file->update(['case_worker_id' => $userId]); // audited + new owner notified (FileCase model)
            if (filled($reason)) {
                activity('file_case')->performedOn($file)->causedBy(auth()->user())
                    ->event('case_worker_changed')->withProperties(['reason' => $reason])
                    ->log('Case worker change reason');
            }
            $changed++;
        }

        return $changed;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // The single searchable column carries the full registry
                // search (see applyRegistrySearch) so search coverage never
                // depends on which columns happen to be visible.
                TextColumn::make('case_no')->label('Case No.')->fontFamily('mono')->sortable()
                    ->searchable(query: fn (Builder $query, string $search) => static::applyRegistrySearch($query, $search)),
                TextColumn::make('client.name')->label('Client')
                    ->description(fn (FileCase $r) => $r->property_address),
                TextColumn::make('template.name')->label('File Type')->toggleable()->wrap()
                    ->description(fn (FileCase $r) => $r->property_type),
                TextColumn::make('currentStage.name')->label('Stage')->badge()->color('warning'),
                TextColumn::make('loan_type')->label('Loan Type')->toggleable()->placeholder('N/A'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'Completed' => 'success',
                    'Pending Approval' => 'warning',
                    'Pending Clarification' => 'danger',
                    default => 'gray',
                }),
                TextColumn::make('priority')->badge()->color(fn (string $state) => match ($state) {
                    'High' => 'danger', 'Medium' => 'warning', default => 'success',
                }),
                TextColumn::make('advocate.name')->label('Advocate')->toggleable()->placeholder('Unassigned'),
                TextColumn::make('paralegal.name')->label('Paralegal')->toggleable()->placeholder('Unassigned'),
                TextColumn::make('caseWorker.name')->label('Case Worker')->toggleable()
                    ->placeholder('⚠ Not assigned')
                    ->description(fn (FileCase $r) => $r->caseWorker?->phone),
                TextColumn::make('sourced_by')->label('Sourced By')->toggleable(isToggledHiddenByDefault: true)->placeholder('—'),
                TextColumn::make('updated_at')->since()->label('Updated')->sortable()
                    ->description(fn (FileCase $r) => $r->updater ? 'by '.$r->updater->name : null),
            ])
            // Status itself is driven by the tabs above the table (see
            // ListFileCases::getTabs) so there is exactly one status control.
            ->filters([
                Filter::make('assigned_to_me')->label('Assigned to me')->toggle()
                    ->query(fn (Builder $query) => $query->assignedTo(auth()->id())),
                Filter::make('my_case_files')->label("I'm the case worker")->toggle()
                    ->query(fn (Builder $query) => $query->where('case_worker_id', auth()->id())),
                Filter::make('no_case_worker')->label('No case worker yet')->toggle()
                    ->query(fn (Builder $query) => $query->whereNull('case_worker_id')),
                SelectFilter::make('case_worker_id')->label('Case Worker')
                    ->options(fn () => User::staff()->whereIn('id', FileCase::whereNotNull('case_worker_id')->select('case_worker_id'))->orderBy('name')->pluck('name', 'id'))
                    ->searchable(),
                SelectFilter::make('sourced_by')->label('Sourced By')
                    ->options(fn () => static::sourcingSuggestions('sourced_by'))->searchable(),
                Filter::make('sla_breached')->label('SLA breached')->toggle()
                    ->query(fn (Builder $query) => $query->slaBreached()),
                Filter::make('completed_this_month')->label('Completed this month')->toggle()
                    ->query(fn (Builder $query) => $query->completedThisMonth()),
                SelectFilter::make('workflow_template_id')->label('File Type')
                    ->relationship('template', 'name'),
                // Stage list grouped by workflow — also the target of the
                // dashboard "Case Pipeline" chart's bar clicks.
                SelectFilter::make('current_stage_id')->label('Stage')
                    ->options(fn () => \App\Models\WorkflowStage::with('template')->orderBy('workflow_template_id')->orderBy('order')->get()
                        ->groupBy(fn ($stage) => $stage->template?->name ?? 'Other')
                        ->map(fn ($stages) => $stages->pluck('name', 'id')->all())
                        ->all())
                    ->searchable(),
                SelectFilter::make('advocate_id')->label('Advocate')
                    ->options(fn () => User::role('advocate')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('paralegal_id')->label('Paralegal')
                    ->options(fn () => User::role('paralegal')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('priority')->options(['Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High']),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'template', 'currentStage', 'advocate', 'paralegal', 'caseWorker', 'updater']))
            ->bulkActions([
                static::changeCaseWorkerBulkAction(),
            ])
            ->actions([
                static::changeCaseWorkerAction(),
                ViewAction::make(),
                EditAction::make(),
                Action::make('advance')
                    ->label('Advance Stage')
                    ->icon('heroicon-o-arrow-right-circle')
                    ->color('success')
                    ->modalWidth('5xl')
                    ->modalHeading(fn (FileCase $record) => "Advance {$record->case_no}")
                    ->visible(fn (FileCase $record) => auth()->user()->hasEffectivePermission('files.edit')
                        && $record->status !== 'Completed'
                        && $record->status !== 'Pending Approval')
                    ->form(function (FileCase $record) {
                        $transitions = app(WorkflowEngine::class)->availableTransitions($record);
                        $missing = $record->documents()->where('is_received', false)->pluck('name');
                        $present = $record->documents()->where('is_received', true)->pluck('name');

                        return [
                            Wizard::make([
                                // Step 1 — a read-only snapshot so whoever is
                                // moving the file sees exactly what's missing
                                // before they commit to a transition.
                                Step::make('Review')
                                    ->description('Confirm the file is ready')
                                    ->icon('heroicon-o-clipboard-document-check')
                                    ->schema([
                                        Placeholder::make('current_stage')
                                            ->label('Current Stage')
                                            ->content($record->currentStage->name),
                                        Placeholder::make('present_docs')
                                            ->label('Documents Received')
                                            ->content($present->isEmpty() ? 'None yet' : $present->implode(', ')),
                                        Placeholder::make('missing_docs')
                                            ->label('Missing Documents')
                                            ->content($missing->isEmpty()
                                                ? new HtmlString('<span class="text-success-600 font-medium">All documents received ✓</span>')
                                                : new HtmlString('<span class="text-danger-600 font-medium">'.$missing->implode(', ').'</span>')),
                                    ]),

                                // Step 2 — pick the actual transition. Options
                                // come straight from workflow_transitions for
                                // this file's current stage, so a differently
                                // configured workflow template just works.
                                Step::make('Destination')
                                    ->description('Choose where this file goes next')
                                    ->icon('heroicon-o-arrow-path')
                                    ->schema([
                                        Select::make('transition_id')
                                            ->label('Move to')
                                            ->options($transitions->pluck('action_label', 'id'))
                                            ->required()
                                            ->live()
                                            ->helperText(function ($state) use ($transitions) {
                                                $transition = $transitions->firstWhere('id', (int) $state);
                                                if (! $transition) {
                                                    return null;
                                                }

                                                return $transition->requires_approval
                                                    ? "This move requires approval from the {$transition->toStage->requiredRole?->name} role before it takes effect."
                                                    : 'This move applies immediately — no approval required.';
                                            }),
                                    ]),

                                // Step 3 — comment + explicit confirmation.
                                Step::make('Confirm')
                                    ->description('Add a note and submit')
                                    ->icon('heroicon-o-check-badge')
                                    ->schema([
                                        Textarea::make('comment')
                                            ->label('Comment (visible in the approval trail)')
                                            ->rows(3),
                                    ]),
                            ])->submitAction(new HtmlString(Blade::render(<<<'BLADE'
                                <x-filament::button type="submit" icon="heroicon-o-paper-airplane">
                                    Submit
                                </x-filament::button>
                            BLADE))),
                        ];
                    })
                    ->action(function (FileCase $record, array $data) {
                        $transition = WorkflowTransition::findOrFail($data['transition_id']);
                        $result = app(WorkflowEngine::class)->requestTransition($record, $transition, auth()->user(), $data['comment'] ?? null);

                        Notification::make()
                            ->title($result instanceof FileCase ? 'Stage updated' : 'Approval requested')
                            ->body($result instanceof FileCase
                                ? "File moved to {$result->currentStage->name}."
                                : 'Waiting on the required approver before the file can move.')
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            TasksRelationManager::class,
            DocumentsRelationManager::class,
            AppointmentsRelationManager::class,
            ApprovalsRelationManager::class,
            StageHistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFileCases::route('/'),
            'create' => Pages\CreateFileCase::route('/create'),
            'view' => Pages\ViewFileCase::route('/{record}'),
            'edit' => Pages\EditFileCase::route('/{record}/edit'),
        ];
    }
}
