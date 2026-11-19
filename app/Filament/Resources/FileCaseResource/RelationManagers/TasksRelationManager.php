<?php

namespace App\Filament\Resources\FileCaseResource\RelationManagers;

use App\Filament\Resources\TaskResource;
use App\Models\Task;
use App\Models\WorkflowStage;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Infolists\Infolist;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Table;

/**
 * The file's own task list — same columns, popup and assignment rules as
 * the main Tasks page, with the file pre-filled and the stage defaulting
 * to wherever the file currently is.
 */
class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $title = 'Tasks';

    protected static ?string $icon = 'heroicon-o-check-circle';

    public function form(Form $form): Form
    {
        $canAssign = fn () => auth()->user()->canAssignTasks();

        return $form->columns(2)->schema([
            TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
            Select::make('workflow_stage_id')->label('Workflow Stage')
                ->options(fn () => WorkflowStage::where('workflow_template_id', $this->getOwnerRecord()->workflow_template_id)
                    ->orderBy('order')->pluck('name', 'id'))
                ->default(fn () => $this->getOwnerRecord()->current_stage_id),
            Select::make('assignee_id')->label('Assigned To')
                ->options(fn () => TaskResource::assigneeOptions())
                ->searchable()->required()
                ->default(fn () => auth()->id())
                ->disabled(fn () => ! $canAssign()),
            DatePicker::make('due_date')->native(false),
            Select::make('priority')->options(Task::PRIORITIES)->default('Medium')->required(),
            Select::make('status')->options(Task::STATUSES)->default('Pending')->required(),
            Textarea::make('notes')->columnSpanFull()->rows(3),
        ]);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return TaskResource::infolist($infolist);
    }

    public function table(Table $table): Table
    {
        return TaskResource::configureTaskTable($table, showFile: false)
            ->recordTitleAttribute('title')
            ->headerActions([
                CreateAction::make()
                    ->visible(fn () => auth()->user()->can('create', Task::class))
                    ->mutateFormDataUsing(function (array $data) {
                        $user = auth()->user();
                        if (! $user->canAssignTasks() || blank($data['assignee_id'] ?? null)) {
                            $data['assignee_id'] = $user->id;
                        }
                        $data['workflow_stage_id'] ??= $this->getOwnerRecord()->current_stage_id;
                        $data['created_by'] = $user->id;

                        return $data;
                    }),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
