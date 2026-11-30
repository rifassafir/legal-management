<?php

namespace App\Filament\Resources\FileCaseResource\RelationManagers;

use App\Models\FileDocument;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Document Checklist';

    protected static ?string $icon = 'heroicon-o-document-text';

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->required()->placeholder('e.g. Encumbrance Certificate (30 yrs)'),
            \Filament\Forms\Components\Textarea::make('notes')->label('Details / notes')->rows(2)
                ->placeholder('e.g. Survey No. 123/4 — 2005 to date; original + 1 attested copy')
                ->helperText('Printed next to the document on the client\'s pending list.'),
            DatePicker::make('requested_at')->label('Requested from client on')->native(false)
                ->default(now())->maxDate(now()),
            Toggle::make('is_received')->label('Received')->default(false),
        ]);
    }

    /** URL of the printable / PDF document list for this file. */
    public function reportUrl(string $scope, bool $print = true): string
    {
        return route('filament.admin.files.documents-report', array_filter([
            'fileCase' => $this->getOwnerRecord(),
            'scope' => $scope,
            'print' => $print ? 1 : null,
        ]));
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->weight('medium')->searchable(),
                // Quick inline notes — saved as you leave the field.
                \Filament\Tables\Columns\TextInputColumn::make('notes')->label('Details / notes')
                    ->placeholder('Add details…')
                    ->rules(['nullable', 'max:1000'])
                    ->disabled(fn () => ! auth()->user()->hasEffectivePermission('files.edit')),
                IconColumn::make('is_received')->boolean()->label('Received'),
                TextColumn::make('requested_at')->label('Requested')->date('d M Y')->placeholder('—')->sortable(),
                TextColumn::make('version')->badge(),
            ])
            ->defaultSort('is_received')
            ->filters([
                TernaryFilter::make('is_received')->label('Status')
                    ->placeholder('All documents')
                    ->trueLabel('Received')
                    ->falseLabel('Pending'),
            ])
            ->headerActions([
                // Client-ready PDF of what's still missing — opens the A4
                // report in a new tab with the "Save as PDF" dialog ready.
                Action::make('export_pending')
                    ->label(fn () => 'Pending list PDF ('.$this->getOwnerRecord()->documents()->where('is_received', false)->count().')')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('primary')
                    ->url(fn () => $this->reportUrl('pending'))
                    ->openUrlInNewTab(),
                ActionGroup::make([
                    Action::make('export_all')
                        ->label('Full checklist PDF')
                        ->icon('heroicon-o-document-text')
                        ->url(fn () => $this->reportUrl('all'))
                        ->openUrlInNewTab(),
                    Action::make('preview_pending')
                        ->label('Preview pending list')
                        ->icon('heroicon-o-eye')
                        ->url(fn () => $this->reportUrl('pending', print: false))
                        ->openUrlInNewTab(),
                ])->tooltip('More export options'),
                CreateAction::make(),
            ])
            ->actions([
                Action::make('mark_received')->label('Received')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (FileDocument $record) => ! $record->is_received)
                    ->action(fn (FileDocument $record) => $record->update(['is_received' => true])),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkAction::make('bulk_received')->label('Mark received')->icon('heroicon-o-check')->color('success')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $records->each->update(['is_received' => true]);
                        Notification::make()->title($records->count().' document(s) marked received')->success()->send();
                    }),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
