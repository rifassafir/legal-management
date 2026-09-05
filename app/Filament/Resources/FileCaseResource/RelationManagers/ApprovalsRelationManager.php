<?php

namespace App\Filament\Resources\FileCaseResource\RelationManagers;

use App\Models\FileApproval;
use App\Services\WorkflowEngine;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ApprovalsRelationManager extends RelationManager
{
    protected static string $relationship = 'approvals';

    protected static ?string $title = 'Approval Trail';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('stage.name')->label('Requested Move To'),
                TextColumn::make('requester.name')->label('Requested By'),
                TextColumn::make('decision')->badge()->color(fn (string $state) => match ($state) {
                    'approved' => 'success',
                    'rejected' => 'danger',
                    'clarification_requested' => 'warning',
                    default => 'gray',
                }),
                TextColumn::make('approver.name')->label('Decided By')->placeholder('—'),
                TextColumn::make('comment')->limit(40),
                TextColumn::make('created_at')->since()->label('Requested'),
            ])
            ->actions([
                Action::make('approve')
                    ->color('success')
                    ->icon('heroicon-o-check-circle')
                    ->visible(fn (FileApproval $record) => $record->decision === 'pending'
                        && auth()->user()->hasEffectivePermission('files.approve'))
                    ->requiresConfirmation()
                    ->form([Textarea::make('comment')->label('Comment (optional)')])
                    ->action(function (FileApproval $record, array $data) {
                        app(WorkflowEngine::class)->decide($record, 'approved', auth()->user(), $data['comment'] ?? null);
                        Notification::make()->title('Stage approved')->success()->send();
                    }),
                Action::make('reject')
                    ->color('danger')
                    ->icon('heroicon-o-x-circle')
                    ->visible(fn (FileApproval $record) => $record->decision === 'pending'
                        && auth()->user()->hasEffectivePermission('files.approve'))
                    ->requiresConfirmation()
                    ->form([Textarea::make('comment')->label('Reason for rejection')->required()])
                    ->action(function (FileApproval $record, array $data) {
                        app(WorkflowEngine::class)->decide($record, 'rejected', auth()->user(), $data['comment']);
                        Notification::make()->title('Approval rejected')->warning()->send();
                    }),
                Action::make('clarify')
                    ->label('Request Clarification')
                    ->color('warning')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->visible(fn (FileApproval $record) => $record->decision === 'pending'
                        && auth()->user()->hasEffectivePermission('files.approve'))
                    ->form([Textarea::make('comment')->label('What is missing / unclear?')->required()])
                    ->action(function (FileApproval $record, array $data) {
                        app(WorkflowEngine::class)->decide($record, 'clarification_requested', auth()->user(), $data['comment']);
                        Notification::make()->title('Clarification requested')->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
