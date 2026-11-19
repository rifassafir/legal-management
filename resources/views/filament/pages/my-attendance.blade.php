<x-filament-panels::page>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">

        {{-- Punch card --}}
        <div class="lg:col-span-1 fi-section rounded-xl bg-white p-6 shadow-sm dark:bg-gray-900 dark:ring-1 dark:ring-white/10">
            <div class="text-center mb-4">
                <div class="text-3xl font-bold" x-data="{ time: '' }" x-init="
                    setInterval(() => { time = new Date().toLocaleTimeString() }, 1000)
                " x-text="time"></div>
                <div class="text-sm text-gray-500 dark:text-gray-400">{{ now()->format('l, d M Y') }}</div>
            </div>

            @if (! $today->clock_in)
                <div class="mb-4">
                    <label class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2 block">Work mode today</label>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (['office' => 'Office', 'wfh' => 'WFH', 'field' => 'Field'] as $value => $label)
                            <button
                                type="button"
                                wire:click="$set('workMode', '{{ $value }}')"
                                @class([
                                    'py-2 rounded-lg text-sm font-medium border transition',
                                    'bg-primary-600 text-white border-primary-600' => $workMode === $value,
                                    'bg-gray-50 text-gray-600 border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700' => $workMode !== $value,
                                ])
                            >{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <button
                    type="button"
                    x-data
                    x-on:click="
                        navigator.geolocation.getCurrentPosition(
                            (pos) => $wire.clockIn(pos.coords.latitude, pos.coords.longitude),
                            ()    => $wire.clockIn(null, null)
                        )
                    "
                    class="w-full py-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold transition"
                >
                    <x-heroicon-o-finger-print class="w-5 h-5 inline-block -mt-1 mr-1" />
                    Clock In
                </button>
            @elseif (! $today->clock_out)
                @php $openBreak = $today->openBreak(); @endphp
                <div class="mb-4 text-center">
                    @if ($openBreak)
                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-amber-50 text-amber-700 text-xs font-semibold dark:bg-amber-900/30 dark:text-amber-400">
                            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                            On break since {{ $openBreak->started_at->format('H:i') }}
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold dark:bg-emerald-900/30 dark:text-emerald-400">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            Clocked in at {{ $today->clock_in->format('H:i') }} · {{ ucfirst($today->work_mode) }}
                        </span>
                    @endif
                </div>

                @if ($today->relationLoaded('breaks') ? $today->breaks->isNotEmpty() : $today->breaks()->exists())
                    <ul class="mb-4 space-y-1 text-xs text-gray-500 dark:text-gray-400">
                        @foreach ($today->breaks as $break)
                            <li>
                                Break {{ $break->times_label }}
                                @if ($break->duration_minutes)
                                    · {{ \App\Models\StaffAttendance::formatMinutes($break->duration_minutes) }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($openBreak)
                    <button
                        type="button"
                        wire:click="endBreak"
                        class="w-full py-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold transition"
                    >
                        Resume Work
                    </button>
                    <p class="mt-2 text-center text-xs text-gray-400">Clock out is available after you resume.</p>
                @else
                    <button
                        type="button"
                        wire:click="startBreak"
                        class="w-full py-3 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 font-semibold transition mb-2 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-300 dark:hover:bg-amber-900/50"
                    >
                        Start Break
                    </button>

                    <button
                        type="button"
                        x-data
                        x-on:click="
                            navigator.geolocation.getCurrentPosition(
                                (pos) => $wire.clockOut(pos.coords.latitude, pos.coords.longitude),
                                ()    => $wire.clockOut(null, null)
                            )
                        "
                        class="w-full py-3 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold transition"
                    >
                        <x-heroicon-o-power class="w-5 h-5 inline-block -mt-1 mr-1" />
                        Clock Out
                    </button>
                @endif
            @else
                <div class="text-center py-4">
                    <x-heroicon-o-check-circle class="w-10 h-10 text-emerald-500 mx-auto mb-2" />
                    <div class="font-semibold">Clocked out</div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">
                        {{ $today->clock_in->format('H:i') }} – {{ $today->clock_out->format('H:i') }}
                        · {{ $today->worked_hours_label }} worked
                        · {{ $today->break_hours_label }} break
                        · {{ ucfirst($today->work_mode) }}
                    </div>
                    @if ($today->breaks->isNotEmpty())
                        <div class="mt-2 text-xs text-gray-400">{{ $today->break_times_label }}</div>
                    @endif
                </div>

                <div class="mb-3 mt-4">
                    <label class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2 block">Resume as</label>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (['office' => 'Office', 'wfh' => 'WFH', 'field' => 'Field'] as $value => $label)
                            <button
                                type="button"
                                wire:click="$set('workMode', '{{ $value }}')"
                                @class([
                                    'py-2 rounded-lg text-sm font-medium border transition',
                                    'bg-primary-600 text-white border-primary-600' => $workMode === $value,
                                    'bg-gray-50 text-gray-600 border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700' => $workMode !== $value,
                                ])
                            >{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <button
                    type="button"
                    x-data
                    x-on:click="
                        navigator.geolocation.getCurrentPosition(
                            (pos) => $wire.clockIn(pos.coords.latitude, pos.coords.longitude),
                            ()    => $wire.clockIn(null, null)
                        )
                    "
                    class="w-full py-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold transition"
                >
                    Resume Work
                </button>
            @endif
        </div>

        {{-- Recent history --}}
        <div class="lg:col-span-2 fi-section rounded-xl bg-white p-4 shadow-sm dark:bg-gray-900 dark:ring-1 dark:ring-white/10">
            <h3 class="text-sm font-semibold mb-3 px-2">Last 14 days</h3>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase text-gray-400">
                        <th class="p-2">Date</th>
                        <th class="p-2">Mode</th>
                        <th class="p-2">In</th>
                        <th class="p-2">Out</th>
                        <th class="p-2">Breaks</th>
                        <th class="p-2">Hours</th>
                        <th class="p-2">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->recentHistory() as $row)
                        <tr class="border-t border-gray-100 dark:border-gray-800">
                            <td class="p-2">{{ $row->work_date->format('d M') }}</td>
                            <td class="p-2 capitalize">{{ $row->work_mode }}</td>
                            <td class="p-2">{{ $row->clock_in?->format('H:i') ?? '—' }}</td>
                            <td class="p-2">{{ $row->clock_out?->format('H:i') ?? '—' }}</td>
                            <td class="p-2" title="{{ $row->break_times_label }}">{{ $row->break_hours_label }}</td>
                            <td class="p-2">{{ $row->worked_hours_label }}</td>
                            <td class="p-2">
                                <span @class([
                                    'px-2 py-0.5 rounded-full text-xs font-medium',
                                    'bg-emerald-50 text-emerald-700' => $row->status === 'present',
                                    'bg-amber-50 text-amber-700' => $row->status === 'late',
                                    'bg-orange-50 text-orange-700' => $row->status === 'half_day',
                                    'bg-rose-50 text-rose-700' => $row->status === 'absent',
                                    'bg-indigo-50 text-indigo-700' => $row->status === 'on_leave',
                                ])>{{ \App\Models\StaffAttendance::STATUSES[$row->status] ?? $row->status }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4 text-center text-gray-400">No attendance recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
