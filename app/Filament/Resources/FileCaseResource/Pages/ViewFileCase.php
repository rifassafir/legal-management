<?php

namespace App\Filament\Resources\FileCaseResource\Pages;

use App\Filament\Resources\FileCaseResource;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewFileCase extends ViewRecord
{
    protected static string $resource = FileCaseResource::class;

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Case Summary')->columns(3)->schema([
                TextEntry::make('case_no')->label('Case No.')->fontFamily('mono'),
                TextEntry::make('currentStage.name')->label('Current Stage')->badge(),
                TextEntry::make('status')->badge(),
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('property_address')->label('Property'),
                TextEntry::make('advocate.name')->label('Advocate'),
                TextEntry::make('notes')->columnSpanFull(),
            ]),
        ]);
    }
}
