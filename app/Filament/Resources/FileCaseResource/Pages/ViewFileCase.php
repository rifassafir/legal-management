<?php

namespace App\Filament\Resources\FileCaseResource\Pages;

use App\Filament\Resources\FileCaseResource;
use App\Models\FileCase;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\Grid;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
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
            Section::make('Case Summary')->columns(4)->extraAttributes(['data-tour' => 'case-summary'])->schema([
                TextEntry::make('case_no')->label('Case No.')->fontFamily('mono')->copyable(),
                TextEntry::make('template.name')->label('File Type'),
                TextEntry::make('currentStage.name')->label('Current Stage')->badge()->color('warning')
                    ->helperText(fn (FileCase $record) => $record->stage_entered_at
                        ? 'since '.$record->stage_entered_at->diffForHumans()
                        : null),
                TextEntry::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'Completed' => 'success',
                    'Pending Approval' => 'warning',
                    'Pending Clarification' => 'danger',
                    default => 'gray',
                }),
                TextEntry::make('client.name')->label('Client')
                    ->helperText(fn (FileCase $record) => $record->client?->phone),
                TextEntry::make('property_type')->placeholder('—'),
                TextEntry::make('loan_type')->label('Loan Type')->placeholder('Not applicable'),
                TextEntry::make('priority')->badge()->color(fn (string $state) => match ($state) {
                    'High' => 'danger', 'Medium' => 'warning', default => 'success',
                }),
                TextEntry::make('property_address')->label('Property')->columnSpan(2)->placeholder('—'),
                TextEntry::make('district')->placeholder('—'),
                TextEntry::make('pincode')->placeholder('—'),
                TextEntry::make('bank_name')->placeholder('—'),
                TextEntry::make('loan_amount')->money('INR')->placeholder('—'),
                TextEntry::make('completed_at')->label('Completed')->dateTime('d M Y, H:i')->placeholder('In progress'),
                TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
            ]),

            Grid::make(2)->schema([
                Section::make('Assignment & Sourcing')->columns(2)->columnSpan(1)->schema([
                    TextEntry::make('caseWorker.name')->label('Case Worker (client POC)')->weight('bold')
                        ->placeholder('⚠ Not assigned')
                        ->helperText(fn (FileCase $record) => $record->caseWorker
                            ? ($record->caseWorker->phone ?: '⚠ No phone number on file')
                            : null)
                        ->url(fn (FileCase $record) => $record->caseWorker?->phone ? 'tel:'.preg_replace('/[^0-9+]/', '', $record->caseWorker->phone) : null)
                        ->columnSpanFull(),
                    TextEntry::make('advocate.name')->label('Advocate')->placeholder('Unassigned'),
                    TextEntry::make('paralegal.name')->label('Paralegal')->placeholder('Unassigned'),
                    TextEntry::make('sourced_by')->label('Sourced By')->placeholder('—'),
                    TextEntry::make('sourcing_channel')->label('Sourcing Channel')->placeholder('—'),
                    TextEntry::make('frontDeskUser.name')->label('Front Desk')->placeholder('—'),
                    TextEntry::make('branch.name')->label('Branch')->placeholder('—'),
                ]),
                Section::make('Record')->columns(2)->columnSpan(1)->schema([
                    TextEntry::make('creator.name')->label('Created By')->placeholder('System'),
                    TextEntry::make('created_at')->label('Created')->dateTime('d M Y, H:i'),
                    TextEntry::make('updater.name')->label('Last Updated By')->placeholder('—'),
                    TextEntry::make('updated_at')->label('Last Updated')->dateTime('d M Y, H:i'),
                ]),
            ]),

            Section::make('Time spent')->icon('heroicon-o-clock')->collapsible()
                ->description('Hands-on task time from task timers (paused time excluded), and how long the file has spent in its stages.')
                ->columns(3)
                ->schema([
                    TextEntry::make('hands_on')->label('Hands-on task time')->weight('bold')
                        ->state(fn (FileCase $record) => \App\Models\TaskTimeEntry::human(
                            $record->timeEntries()->get()->sum(fn ($e) => $e->seconds()))),
                    TextEntry::make('by_person')->label('By person')
                        ->state(fn (FileCase $record) => $record->timeEntries()->with('user')->get()
                            ->groupBy('user_id')
                            ->map(fn ($rows) => $rows->first()->user?->name.': '.\App\Models\TaskTimeEntry::human($rows->sum(fn ($e) => $e->seconds())))
                            ->values()->all() ?: ['—'])
                        ->listWithLineBreaks(),
                    TextEntry::make('in_stages')->label('Time in stages (elapsed)')
                        ->state(fn (FileCase $record) => \App\Models\StaffAttendance::formatMinutes($record->totalMinutesSpent())),
                ]),

            Section::make('Audit Trail')->extraAttributes(['data-tour' => 'audit-trail'])
                ->description('Every change to this file and its tasks, appointments and documents — who did it and when. Read-only.')
                ->icon('heroicon-o-shield-check')
                ->collapsible()
                ->collapsed()
                ->schema([
                    ViewEntry::make('audit_trail')->hiddenLabel()
                        ->view('filament.infolists.audit-trail', ['source' => 'file']),
                ]),
        ]);
    }
}
