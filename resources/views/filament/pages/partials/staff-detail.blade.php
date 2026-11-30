@php
    use App\Filament\Resources\FileCaseResource;
    use App\Filament\Resources\TaskResource;
    use App\Models\TaskTimeEntry;

    $counts = $this->personTaskCounts($who);
    $tasks = $this->personTasks($who);
    $files = $this->personFiles($who);

    $taskColor = fn (string $s) => match ($s) {
        'Completed' => 'success', 'In Progress' => 'warning', 'Paused' => 'info', default => 'gray',
    };
    $fileColor = fn (string $s) => match ($s) {
        'Completed' => 'success', 'Pending Approval' => 'warning', 'Pending Clarification' => 'danger', default => 'gray',
    };
    $chip = 'rounded-full px-2.5 py-1 text-xs font-medium transition ring-1';
    $chipOn = 'bg-primary-600 text-white ring-primary-600';
    $chipOff = 'bg-white text-gray-600 ring-gray-200 hover:bg-gray-50 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10';
@endphp

<div class="space-y-4">
    {{-- Status summary for this person --}}
    <div class="flex flex-wrap items-center gap-2 text-xs">
        <span class="me-1 font-semibold text-gray-950 dark:text-white">{{ $who->name }}'s tasks:</span>
        @foreach (['Pending' => 'gray', 'In Progress' => 'warning', 'Paused' => 'info', 'Overdue' => 'danger', 'Completed' => 'success'] as $label => $color)
            <x-filament::badge :color="$counts[$label] ? $color : 'gray'">
                {{ $label }} · {{ $counts[$label] }}{{ $label === 'Completed' && $period !== 'all' ? ' (period)' : '' }}
            </x-filament::badge>
        @endforeach
        @if ($running = app(\App\Services\TaskTimer::class)->runningFor($who))
            <span class="ms-auto inline-flex items-center gap-1.5 text-warning-700 dark:text-warning-400">
                <span class="h-2 w-2 animate-pulse rounded-full bg-warning-500" aria-hidden="true"></span>
                Working on: <strong>{{ $running->task?->title }}</strong>
            </span>
        @endif
    </div>

    {{-- Side by side only on genuinely wide screens; min-w-0 lets each card scroll its own table. --}}
    <div class="grid gap-4 2xl:grid-cols-2 [&>*]:min-w-0">
        {{-- Tasks --}}
        <section class="rounded-xl bg-white ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" aria-label="Tasks">
            <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3 dark:border-white/10">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Assigned tasks</h3>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filter tasks">
                    @foreach (\App\Filament\Pages\StaffPerformance::TASK_VIEWS as $key => $label)
                        <button type="button" wire:click="$set('taskView', '{{ $key }}')" aria-pressed="{{ $taskView === $key ? 'true' : 'false' }}"
                                class="{{ $chip }} {{ $taskView === $key ? $chipOn : $chipOff }}">{{ $label }}</button>
                    @endforeach
                </div>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase text-gray-400">
                            <th class="px-4 py-2">Task</th>
                            <th class="px-2 py-2">Status</th>
                            <th class="px-2 py-2">Due</th>
                            <th class="px-4 py-2 text-right">Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tasks as $task)
                            <tr class="border-t border-gray-50 align-top dark:border-white/5">
                                <td class="px-4 py-2">
                                    <a href="{{ TaskResource::getUrl('view', ['record' => $task]) }}"
                                       class="font-medium text-gray-950 hover:text-primary-600 hover:underline dark:text-white dark:hover:text-primary-400">{{ $task->title }}</a>
                                    <div class="text-xs text-gray-500">
                                        @if ($task->fileCase)
                                            <a href="{{ FileCaseResource::getUrl('view', ['record' => $task->fileCase]) }}" class="font-mono hover:underline">{{ $task->fileCase->case_no }}</a>
                                            · {{ $task->fileCase->client?->name }}
                                        @else
                                            No file
                                        @endif
                                        @if ($task->stage) · {{ $task->stage->name }} @endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-2 py-2">
                                    <x-filament::badge :color="$taskColor($task->status)" class="w-fit">{{ $task->status }}</x-filament::badge>
                                    @if ($task->priority === 'High')
                                        <div class="mt-1 text-[11px] font-medium text-danger-600 dark:text-danger-400">High priority</div>
                                    @endif
                                </td>
                                <td @class(['px-2 py-2 whitespace-nowrap text-xs', 'font-semibold text-danger-600 dark:text-danger-400' => $task->isOverdue(), 'text-gray-500' => ! $task->isOverdue()])>
                                    {{ $task->due_date?->format('d M') ?? '—' }}
                                    @if ($task->isOverdue()) <div>overdue</div> @endif
                                    @if ($task->status === 'Completed' && $task->completed_at)
                                        <div class="text-gray-400">done {{ $task->completed_at->format('d M') }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-right text-xs tabular-nums text-gray-600 dark:text-gray-300">
                                    {{ TaskTimeEntry::human($task->timeEntries->sum(fn ($e) => $e->seconds())) }}
                                    @if ($task->status === 'In Progress') <div class="text-warning-600 dark:text-warning-400">● running</div> @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">No {{ strtolower(\App\Filament\Pages\StaffPerformance::TASK_VIEWS[$taskView]) }} tasks.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <footer class="border-t border-gray-100 px-4 py-2 text-right dark:border-white/10">
                <a href="{{ TaskResource::getUrl('index', ['activeTab' => 'all', 'tableFilters' => ['assignee_id' => ['value' => $who->id]]]) }}"
                   class="text-xs font-medium text-primary-600 hover:underline dark:text-primary-400">Open in Tasks →</a>
            </footer>
        </section>

        {{-- Files / cases --}}
        <section class="rounded-xl bg-white ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" aria-label="Files">
            <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3 dark:border-white/10">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Files &amp; cases</h3>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filter files">
                    @foreach (\App\Filament\Pages\StaffPerformance::FILE_VIEWS as $key => $label)
                        <button type="button" wire:click="$set('fileView', '{{ $key }}')" aria-pressed="{{ $fileView === $key ? 'true' : 'false' }}"
                                class="{{ $chip }} {{ $fileView === $key ? $chipOn : $chipOff }}">{{ $label }}</button>
                    @endforeach
                </div>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase text-gray-400">
                            <th class="px-4 py-2">File</th>
                            <th class="px-2 py-2">Their role</th>
                            <th class="px-2 py-2">Stage / status</th>
                            <th class="px-4 py-2 text-right">Their open tasks</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($files as $file)
                            <tr class="border-t border-gray-50 align-top dark:border-white/5">
                                <td class="px-4 py-2">
                                    <a href="{{ FileCaseResource::getUrl('view', ['record' => $file]) }}"
                                       class="font-mono font-medium text-gray-950 hover:text-primary-600 hover:underline dark:text-white dark:hover:text-primary-400">{{ $file->case_no }}</a>
                                    <div class="text-xs text-gray-500">{{ $file->client?->name }}@if ($file->property_address) · {{ \Illuminate\Support\Str::limit($file->property_address, 40) }}@endif</div>
                                </td>
                                <td class="px-2 py-2 text-xs">
                                    @foreach ($file->person_roles as $role)
                                        <span @class(['block', 'font-semibold text-primary-700 dark:text-primary-400' => $role === 'Case Worker', 'text-gray-600 dark:text-gray-300' => $role !== 'Case Worker'])>{{ $role }}</span>
                                    @endforeach
                                </td>
                                <td class="px-2 py-2">
                                    <div class="text-xs text-gray-700 dark:text-gray-200">{{ $file->currentStage?->name }}</div>
                                    <x-filament::badge :color="$fileColor($file->status)" class="mt-1 w-fit whitespace-nowrap">{{ $file->status }}</x-filament::badge>
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ $file->open_tasks_count ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">No {{ strtolower(\App\Filament\Pages\StaffPerformance::FILE_VIEWS[$fileView]) }} files.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <footer class="border-t border-gray-100 px-4 py-2 text-right dark:border-white/10">
                <a href="{{ FileCaseResource::getUrl('index', ['activeTab' => 'all', 'tableFilters' => ['case_worker_id' => ['value' => $who->id]]]) }}"
                   class="text-xs font-medium text-primary-600 hover:underline dark:text-primary-400">Their case files in the registry →</a>
            </footer>
        </section>
    </div>
</div>
