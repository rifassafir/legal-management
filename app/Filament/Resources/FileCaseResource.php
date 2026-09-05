<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FileCaseResource\Pages;
use App\Filament\Resources\FileCaseResource\RelationManagers\ApprovalsRelationManager;
use App\Filament\Resources\FileCaseResource\RelationManagers\AppointmentsRelationManager;
use App\Filament\Resources\FileCaseResource\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\FileCaseResource\RelationManagers\StageHistoryRelationManager;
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

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Case Details')->columns(2)->schema([
                TextInput::make('case_no')->label('Case No.')->disabled()->dehydrated(false)
                    ->placeholder('Auto-generated on save'),
                Select::make('client_id')->relationship('client', 'name')->searchable()->required(),
                Select::make('workflow_template_id')->relationship('template', 'name')
                    ->label('Workflow Template')->required()->live()
                    ->helperText('Determines which stages this file will move through.'),
                Select::make('property_type')->options([
                    'Apartment' => 'Apartment', 'Residential' => 'Residential',
                    'Agricultural' => 'Agricultural', 'Commercial' => 'Commercial',
                ])->required(),
                Select::make('loan_type')->label('Loan Type')->required()->options([
                    'Housing Loan' => 'Housing Loan',
                    'Purchase Loan' => 'Purchase Loan',
                    'Mortgage Loan' => 'Mortgage Loan',
                    'Loan Against Property' => 'Loan Against Property',
                    'Top-up Loan' => 'Top-up Loan',
                    'Takeover Loan' => 'Takeover Loan',
                    'Supplementary Legal Opinion' => 'Supplementary Legal Opinion',
                ]),
                TextInput::make('sourcing_channel')->label('Sourcing Channel')
                    ->placeholder('e.g. Bank DSA, Walk-in, Branch Referral'),
                TextInput::make('sourced_by')->label('Sourced By')->placeholder('Agent / bank officer name'),
                TextInput::make('property_address')->columnSpanFull(),
                TextInput::make('district'),
                TextInput::make('pincode')->maxLength(10),
                TextInput::make('bank_name'),
                TextInput::make('loan_amount')->numeric()->prefix('₹'),
                Select::make('priority')->options(['Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High'])->default('Medium'),
                Select::make('advocate_id')->label('Advocate')
                    ->options(fn () => User::role('advocate')->pluck('name', 'id'))->searchable(),
                Select::make('paralegal_id')->label('Paralegal')
                    ->options(fn () => User::role('paralegal')->pluck('name', 'id'))->searchable(),
                Textarea::make('notes')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('case_no')->label('Case No.')->fontFamily('mono')->searchable(),
                TextColumn::make('client.name')->label('Client')->searchable()
                    ->description(fn (FileCase $r) => $r->property_address),
                TextColumn::make('currentStage.name')->label('Stage')->badge()->color('warning'),
                TextColumn::make('loan_type')->label('Loan Type')->toggleable()->placeholder('—'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'Completed' => 'success',
                    'Pending Approval' => 'warning',
                    'Pending Clarification' => 'danger',
                    default => 'gray',
                }),
                TextColumn::make('priority')->badge()->color(fn (string $state) => match ($state) {
                    'High' => 'danger', 'Medium' => 'warning', default => 'success',
                }),
                TextColumn::make('advocate.name')->label('Advocate')->toggleable(),
                TextColumn::make('updated_at')->since()->label('Updated'),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'New' => 'New', 'On Track' => 'On Track', 'Pending Approval' => 'Pending Approval',
                    'Pending Clarification' => 'Pending Clarification', 'Completed' => 'Completed',
                ]),
                SelectFilter::make('priority')->options(['Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High']),
            ])
            ->actions([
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
                        $result = app(WorkflowEngine::class)->requestTransition($record, $transition, auth()->user());

                        if ($result instanceof \App\Models\FileApproval && ! empty($data['comment'])) {
                            $result->update(['comment' => $data['comment']]);
                        }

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
