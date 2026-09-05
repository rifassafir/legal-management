<x-filament-panels::page>
    <div class="fi-section rounded-xl bg-white p-4 shadow-sm dark:bg-gray-900 dark:ring-1 dark:ring-white/10 overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-xs uppercase text-gray-400 border-b border-gray-100 dark:border-gray-800">
                    <th class="p-3">Staff</th>
                    <th class="p-3">Role</th>
                    <th class="p-3 text-center">Files Assigned</th>
                    <th class="p-3 text-center">Files Completed</th>
                    <th class="p-3 text-center">Tasks Assigned</th>
                    <th class="p-3 text-center">Tasks Pending</th>
                    <th class="p-3 text-center">Overdue</th>
                    <th class="p-3">Completion Rate</th>
                    <th class="p-3 text-center">Avg. Turnaround</th>
                    <th class="p-3 text-center">Avg. Hrs/Stage</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->getRows() as $row)
                    <tr class="border-b border-gray-50 dark:border-gray-800">
                        <td class="p-3">
                            <div class="flex items-center gap-2">
                                <span class="w-7 h-7 rounded-full bg-primary-100 text-primary-700 dark:bg-primary-900/40 dark:text-primary-400 flex items-center justify-center text-xs font-bold">
                                    {{ mb_substr($row['user']->name, 0, 1) }}
                                </span>
                                {{ $row['user']->name }}
                            </div>
                        </td>
                        <td class="p-3 capitalize text-gray-500">{{ str_replace('_', ' ', $row['role']) }}</td>
                        <td class="p-3 text-center">{{ $row['files_assigned'] }}</td>
                        <td class="p-3 text-center">{{ $row['files_completed'] }}</td>
                        <td class="p-3 text-center">{{ $row['tasks_assigned'] }}</td>
                        <td class="p-3 text-center">{{ $row['tasks_pending'] }}</td>
                        <td class="p-3 text-center">
                            @if ($row['tasks_overdue'] > 0)
                                <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 text-xs font-semibold dark:bg-rose-900/30 dark:text-rose-400">
                                    {{ $row['tasks_overdue'] }}
                                </span>
                            @else
                                <span class="text-gray-300">0</span>
                            @endif
                        </td>
                        <td class="p-3">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-800 overflow-hidden min-w-[80px]">
                                    <div class="h-2 bg-emerald-500" style="width: {{ $row['completion_rate'] }}%"></div>
                                </div>
                                <span class="text-xs text-gray-500 w-9">{{ $row['completion_rate'] }}%</span>
                            </div>
                        </td>
                        <td class="p-3 text-center text-gray-500">
                            {{ $row['avg_turnaround'] !== null ? $row['avg_turnaround'].' days' : '—' }}
                        </td>
                        <td class="p-3 text-center text-gray-500">
                            {{ $row['avg_hours_per_stage'] !== null ? $row['avg_hours_per_stage'].' hrs' : '—' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
