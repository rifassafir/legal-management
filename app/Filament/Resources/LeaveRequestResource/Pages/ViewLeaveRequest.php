<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Resources\LeaveRequestResource;
use App\Services\LeaveService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewLeaveRequest extends ViewRecord
{
    protected static string $resource = LeaveRequestResource::class;

    protected function getHeaderActions(): array
    {
        $service = fn () => app(LeaveService::class);

        return [
            Action::make('approve')->icon('heroicon-o-check')->color('success')
                ->visible(fn () => $service()->canAct(auth()->user(), $this->record))
                ->form([Textarea::make('comment')->label('Comment (optional)')->rows(2)])
                ->action(function (array $data) use ($service) {
                    $result = $service()->approve($this->record, auth()->user(), $data['comment'] ?? null);
                    $this->record->refresh();
                    Notification::make()->success()
                        ->title($result->status === 'approved' ? 'Leave approved' : 'Approved — sent to level '.$result->current_level)
                        ->send();
                }),
            Action::make('reject')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn () => $service()->canAct(auth()->user(), $this->record))
                ->form([Textarea::make('comment')->label('Reason (sent to the employee)')->required()->rows(2)])
                ->action(function (array $data) use ($service) {
                    $service()->reject($this->record, auth()->user(), $data['comment']);
                    $this->record->refresh();
                    Notification::make()->title('Leave rejected')->warning()->send();
                }),
            Action::make('request_cancellation')->label('Request cancellation')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn () => $service()->canRequestCancellation(auth()->user(), $this->record))
                ->form([Textarea::make('reason')->label('Why do you need to cancel?')->required()->rows(2)])
                ->action(function (array $data) use ($service) {
                    $service()->requestCancellation($this->record, auth()->user(), $data['reason']);
                    $this->record->refresh();
                    Notification::make()->title('Cancellation requested — your approver has been notified')->success()->send();
                }),
            Action::make('approve_cancellation')->label('Accept cancellation')->icon('heroicon-o-check')->color('success')
                ->visible(fn () => $service()->canReviewCancellation(auth()->user(), $this->record))
                ->form([Textarea::make('comment')->label('Comment (optional)')->rows(2)])
                ->action(function (array $data) use ($service) {
                    $service()->approveCancellation($this->record, auth()->user(), $data['comment'] ?? null);
                    $this->record->refresh();
                    Notification::make()->title('Cancellation accepted')->success()->send();
                }),
            Action::make('reject_cancellation')->label('Decline cancellation')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn () => $service()->canReviewCancellation(auth()->user(), $this->record))
                ->form([Textarea::make('comment')->label('Reason (sent to the employee)')->required()->rows(2)])
                ->action(function (array $data) use ($service) {
                    $service()->rejectCancellation($this->record, auth()->user(), $data['comment']);
                    $this->record->refresh();
                    Notification::make()->title('Cancellation request declined')->warning()->send();
                }),
            Action::make('cancel_leave')->label('Cancel leave')->icon('heroicon-o-no-symbol')->color('gray')
                ->visible(fn () => $service()->canCancel(auth()->user(), $this->record))
                ->requiresConfirmation()
                ->form([Textarea::make('reason')->label('Reason (optional)')->rows(2)])
                ->action(function (array $data) use ($service) {
                    $service()->cancel($this->record, auth()->user(), $data['reason'] ?? null);
                    $this->record->refresh();
                    Notification::make()->title('Leave cancelled')->success()->send();
                }),
        ];
    }
}
