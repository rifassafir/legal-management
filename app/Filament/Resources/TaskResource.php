<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TaskResource\Pages;
use App\Models\FileCase;
use App\Models\Task;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-circle';

    protected static ?string $navigationGroup = 'Case Management';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->required()->columnSpanFull(),
            Select::make('file_case_id')->label('Linked File')->options(fn () => FileCase::pluck('case_no', 'id'))->searchable(),
            Select::make('assignee_id')->relationship('assignee', 'name')->searchable(),
            Select::make('priority')->options(['Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High'])->default('Medium'),
            Select::make('status')->options(['Pending' => 'Pending', 'In Progress' => 'In Progress', 'Completed' => 'Completed'])->default('Pending'),
            DatePicker::make('due_date'),
            Textarea::make('notes')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->searchable(),
            TextColumn::make('fileCase.case_no')->label('File')->fontFamily('mono'),
            TextColumn::make('assignee.name')->label('Assignee'),
            TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                'Completed' => 'success', 'In Progress' => 'warning', default => 'gray',
            }),
            TextColumn::make('priority')->badge()->color(fn (string $state) => match ($state) {
                'High' => 'danger', 'Medium' => 'warning', default => 'success',
            }),
            TextColumn::make('due_date')->date(),
        ])->filters([
            SelectFilter::make('status')->options(['Pending' => 'Pending', 'In Progress' => 'In Progress', 'Completed' => 'Completed']),
        ])->actions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTasks::route('/'),
            'create' => Pages\CreateTask::route('/create'),
            'edit' => Pages\EditTask::route('/{record}/edit'),
        ];
    }
}
