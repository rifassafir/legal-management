<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\TaskResource;
use App\Models\Task;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Staff-specific "My Tasks": only the signed-in person's pending and
 * in-progress tasks, overdue first. Clicking a row opens the same task
 * details popup used on the Tasks page.
 */
class MyTasksWidget extends BaseWidget
{
    protected static ?int $sort = -2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    protected static ?string $heading = 'My Tasks';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->roles()->where('name', '!=', 'client')->exists();
    }

    public function table(Table $table): Table
    {
        return TaskResource::configureTaskTable($table, showFile: true, withEditActions: false)
            ->query(fn () => Task::query()
                ->where('assignee_id', auth()->id())
                ->open()
                // Overdue first, then soonest due, undated last.
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date'))
            ->defaultSort(null)
            ->heading('My Tasks')
            ->description('Your pending and in-progress work. Click a task for details.')
            ->headerActions([
                \Filament\Tables\Actions\Action::make('all')->label('Open Tasks page')->link()
                    ->url(TaskResource::getUrl('index', ['activeTab' => 'mine'])),
            ])
            ->emptyStateHeading('Nothing assigned to you')
            ->emptyStateDescription('Tasks assigned to you will show up here.')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }
}
