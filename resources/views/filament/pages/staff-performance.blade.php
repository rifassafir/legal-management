<x-filament-panels::page>
    @php
        $rows = $this->getRows();
        $totals = $this->getTotals($rows);
        $stageRows = $this->getStageRows();
        $fmt = fn ($v, string $suffix = '') => $v === null ? '—' : $v.$suffix;
    @endphp

    {{-- Period picker --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-lg bg-gray-100 p-1 dark:bg-white/5">
            @foreach (\App\Filament\Pages\StaffPerformance::PERIODS as $value => $label)
                <button type="button" wire:click="$set('period', '{{ $value }}')"
                    @class([
                        'rounded-md px-3 py-1.5 text-sm font-medium transition',
                        'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' => $period === (string) $value,
                        'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200' => $period !== (string) $value,
                    ])>{{ $label }}</button>
            @endforeach
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">
            Rates and averages cover the selected period · open/overdue counts are as of now
        </p>
    </div>

    {{-- Headline numbers --}}
    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        @foreach ([
            ['Open tasks', $totals['tasks_open'], null],
            ['Overdue', $totals['tasks_overdue'], $totals['tasks_overdue'] > 0 ? 'text-rose-600 dark:text-rose-400' : null],
            ['Tasks completed', $totals['tasks_completed'], null],
            ['Completion rate', $fmt($totals['completion_rate'], '%'), null],
            ['Avg task turnaround', $fmt($totals['avg_task_hours'], ' hrs'), null],
            ['Files completed', $totals['files_completed'], null],
        ] as [$label, $value, $class])
            <div class="fi-section rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $label }}</div>
                <div @class(['mt-1 text-2xl font-semibold tabular-nums text-gray-950 dark:text-white', $class])>{{ $value }}</div>
            </div>
        @endforeach
    </div>

    {{-- Per person --}}
    <x-filament::section heading="By staff member" description="Completion rate = share of tasks assigned in the period that are now complete. On-time = completed on or before the due date. Turnaround = assignment → completion.">
        <div class="-mx-6 -mb-6 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-left text-xs uppercase text-gray-400 dark:border-gray-800">
                        <th class="p-3">Staff</th>
                        <th class="p-3 text-center">Open Tasks</th>
                        <th class="p-3 text-center">Overdue</th>
                        <th class="p-3 text-center">Assigned / Done</th>
                        <th class="p-3">Completion</th>
                        <th class="p-3 text-center">On-time</th>
                        <th class="p-3 text-center">Avg Task Turnaround</th>
                        <th class="p-3 text-center">Open / Done Files</th>
                        <th class="p-3 text-center">Avg File Turnaround</th>
                        <th class="p-3 text-center">Avg Hrs / Stage</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="border-b border-gray-50 dark:border-gray-800">
                            <td class="p-3">
                                <div class="flex items-center gap-2">
                                    <span class="flex h-7 w-7 items-center justify-center rounded-full bg-primary-100 text-xs font-bold text-primary-700 dark:bg-primary-900/40 dark:text-primary-400">
                                        {{ mb_substr($row['user']->name, 0, 1) }}
                                    </span>
                                    <div>
                                        <div class="font-medium text-gray-950 dark:text-white">{{ $row['user']->name }}</div>
                                        <div class="text-xs capitalize text-gray-500">{{ str_replace('_', ' ', $row['role']) }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="p-3 text-center tabular-nums">{{ $row['tasks_open'] }}</td>
                            <td class="p-3 text-center">
                                @if ($row['tasks_overdue'] > 0)
                                    <span class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700 dark:bg-rose-900/30 dark:text-rose-400">{{ $row['tasks_overdue'] }}</span>
                                @else
                                    <span class="text-gray-300 dark:text-gray-600">0</span>
                                @endif
                            </td>
                            <td class="p-3 text-center tabular-nums">{{ $row['tasks_assigned'] }} / {{ $row['tasks_completed'] }}</td>
                            <td class="p-3">
                                @if ($row['completion_rate'] === null)
                                    <span class="text-gray-400">—</span>
                                @else
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 min-w-[80px] flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                            <div class="h-2 bg-emerald-500" style="width: {{ $row['completion_rate'] }}%"></div>
                                        </div>
                                        <span class="w-9 text-xs tabular-nums text-gray-500">{{ $row['completion_rate'] }}%</span>
                                    </div>
                                @endif
                            </td>
                            <td class="p-3 text-center tabular-nums text-gray-600 dark:text-gray-300">{{ $fmt($row['on_time_rate'], '%') }}</td>
                            <td class="p-3 text-center tabular-nums text-gray-600 dark:text-gray-300">{{ $fmt($row['avg_task_hours'], ' hrs') }}</td>
                            <td class="p-3 text-center tabular-nums">{{ $row['files_open'] }} / {{ $row['files_completed'] }}</td>
                            <td class="p-3 text-center tabular-nums text-gray-600 dark:text-gray-300">{{ $fmt($row['avg_file_days'], ' days') }}</td>
                            <td class="p-3 text-center tabular-nums text-gray-600 dark:text-gray-300" title="{{ $row['stages_handled'] }} stage visit(s)">{{ $fmt($row['avg_hours_per_stage'], ' hrs') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="p-6 text-center text-gray-400">No staff found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    {{-- Per stage --}}
    <x-filament::section heading="Stage durations" description="How long files actually spend in each workflow stage (visits that ended in the period) against the stage's SLA, and what is sitting there right now.">
        <div class="-mx-6 -mb-6 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-left text-xs uppercase text-gray-400 dark:border-gray-800">
                        <th class="p-3">Workflow</th>
                        <th class="p-3">Stage</th>
                        <th class="p-3 text-center">SLA</th>
                        <th class="p-3 text-center">Completed Visits</th>
                        <th class="p-3 text-center">Avg Duration</th>
                        <th class="p-3 text-center">Longest</th>
                        <th class="p-3 text-center">Within SLA</th>
                        <th class="p-3 text-center">In Stage Now</th>
                        <th class="p-3 text-center">Oldest Waiting</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stageRows as $s)
                        @php $overSla = $s['sla_hours'] && $s['avg_hours'] !== null && $s['avg_hours'] > $s['sla_hours']; @endphp
                        <tr class="border-b border-gray-50 dark:border-gray-800">
                            <td class="p-3 text-xs text-gray-500">{{ $s['template'] }}</td>
                            <td class="p-3 font-medium text-gray-950 dark:text-white">{{ $s['stage'] }}</td>
                            <td class="p-3 text-center tabular-nums text-gray-500">{{ $s['sla_hours'] ? $s['sla_hours'].' hrs' : '—' }}</td>
                            <td class="p-3 text-center tabular-nums">{{ $s['visits'] }}</td>
                            <td @class(['p-3 text-center tabular-nums', 'font-semibold text-rose-600 dark:text-rose-400' => $overSla])>{{ $fmt($s['avg_hours'], ' hrs') }}</td>
                            <td class="p-3 text-center tabular-nums text-gray-500">{{ $fmt($s['max_hours'], ' hrs') }}</td>
                            <td class="p-3 text-center tabular-nums">{{ $fmt($s['within_sla'], '%') }}</td>
                            <td class="p-3 text-center tabular-nums">{{ $s['open_now'] }}</td>
                            <td @class(['p-3 text-center tabular-nums', 'text-rose-600 dark:text-rose-400' => $s['sla_hours'] && $s['oldest_open_hours'] > $s['sla_hours']])>{{ $fmt($s['oldest_open_hours'], ' hrs') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="p-6 text-center text-gray-400">No stage history in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
