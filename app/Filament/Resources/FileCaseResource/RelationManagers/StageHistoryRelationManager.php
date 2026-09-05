<?php

namespace App\Filament\Resources\FileCaseResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Read-only: rows here are written automatically by WorkflowEngine on every
 * stage transition, never edited by hand. This is the file-level view of
 * the "how many hours are spent on each file" requirement.
 */
class StageHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'stageHistory';

    protected static ?string $title = 'Time in Each Stage';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('stage.name')->label('Stage'),
                TextColumn::make('handler.name')->label('Handled By')->placeholder('—'),
                TextColumn::make('entered_at')->dateTime('d M Y, H:i'),
                TextColumn::make('left_at')->dateTime('d M Y, H:i')->placeholder('Still here'),
                TextColumn::make('duration_minutes')
                    ->label('Duration')
                    ->formatStateUsing(fn (?int $state) => $state
                        ? sprintf('%dh %dm', intdiv($state, 60), $state % 60)
                        : 'In progress'),
            ])
            ->defaultSort('entered_at', 'desc');
    }
}
