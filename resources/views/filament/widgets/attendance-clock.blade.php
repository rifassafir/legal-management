@php
    $openBreak = $today?->exists ? $today->openBreak() : null;
    $state = match (true) {
        (bool) $today?->isOnLeave() => 'leave',
        ! $today?->clock_in => 'out',
        (bool) $today->clock_out => 'done',
        (bool) $openBreak => 'break',
        default => 'in',
    };
    // Net minutes so far today (gross minus completed breaks), for the live readout.
    $workedSoFar = $today?->clock_in && ! $today->clock_out
        ? max(0, $today->clock_in->diffInMinutes(now()) - (int) $today->breaks->whereNotNull('ended_at')->sum('duration_minutes'))
        : $today?->worked_minutes;
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-finger-print" heading="Attendance">
        <x-slot name="headerEnd">
            <span class="text-xs text-gray-500 dark:text-gray-400" x-data="{ t: '' }"
                  x-init="t = new Date().toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'}); setInterval(() => t = new Date().toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'}), 15000)"
                  x-text="t"></span>
        </x-slot>

        <div class="space-y-3">
            {{-- Status line --}}
            <div class="flex items-center gap-2 text-sm">
                <span @class([
                    'inline-block h-2.5 w-2.5 rounded-full',
                    'bg-gray-400' => $state === 'out',
                    'bg-emerald-500' => $state === 'in',
                    'bg-amber-500' => $state === 'break',
                    'bg-sky-500' => $state === 'done',
                    'bg-indigo-500' => $state === 'leave',
                ])></span>
                <span class="font-medium text-gray-950 dark:text-white">
                    @switch($state)
                        @case('leave') On approved leave today ({{ $today->leaveRequest?->leaveType?->name ?? 'Leave' }}) @break
                        @case('out') Not clocked in @break
                        @case('in') Working since {{ $today->clock_in->format('H:i') }} · {{ strtoupper($today->work_mode) }} @break
                        @case('break') On break since {{ $openBreak->started_at->format('H:i') }} @break
                        @case('done') Clocked out at {{ $today->clock_out->format('H:i') }} @break
                    @endswitch
                </span>
            </div>

            @if (! in_array($state, ['out', 'leave'], true))
                <dl class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-white/5">
                        <dt class="text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400">In</dt>
                        <dd class="text-sm font-semibold text-gray-950 dark:text-white">{{ $today->clock_in->format('H:i') }}</dd>
                    </div>
                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-white/5">
                        <dt class="text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Worked</dt>
                        <dd class="text-sm font-semibold text-gray-950 dark:text-white">{{ \App\Models\StaffAttendance::formatMinutes($workedSoFar) }}</dd>
                    </div>
                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-white/5">
                        <dt class="text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400">Breaks</dt>
                        <dd class="text-sm font-semibold text-gray-950 dark:text-white">{{ $today->break_hours_label }}</dd>
                    </div>
                </dl>
            @endif

            {{-- Work mode picker (before clock-in, or when resuming after clock-out) --}}
            @if (in_array($state, ['out', 'done', 'leave'], true))
                <div class="grid grid-cols-3 gap-2">
                    @foreach (['office' => 'Office', 'wfh' => 'WFH', 'field' => 'Field'] as $value => $label)
                        <button type="button" wire:click="setWorkMode('{{ $value }}')"
                            @class([
                                'rounded-lg border py-1.5 text-xs font-medium transition',
                                'border-primary-600 bg-primary-600 text-white' => $workMode === $value,
                                'border-gray-200 bg-white text-gray-700 hover:bg-gray-50 dark:border-white/10 dark:bg-white/5 dark:text-gray-300' => $workMode !== $value,
                            ])>{{ $label }}</button>
                    @endforeach
                </div>
            @endif

            {{-- Actions --}}
            <div class="flex flex-wrap gap-2">
                @if (in_array($state, ['out', 'done', 'leave'], true))
                    <x-filament::button color="success" icon="heroicon-o-finger-print" class="flex-1"
                        x-data
                        x-on:click="navigator.geolocation
                            ? navigator.geolocation.getCurrentPosition((p) => $wire.clockIn(p.coords.latitude, p.coords.longitude), () => $wire.clockIn(null, null), { timeout: 8000 })
                            : $wire.clockIn(null, null)">
                        {{ match ($state) { 'done' => 'Resume Work', 'leave' => 'Clock In Anyway', default => 'Clock In' } }}
                    </x-filament::button>
                @elseif ($state === 'break')
                    <x-filament::button color="success" icon="heroicon-o-play" class="flex-1" wire:click="endBreak">
                        End Break
                    </x-filament::button>
                @else
                    <x-filament::button color="warning" outlined icon="heroicon-o-pause" class="flex-1" wire:click="startBreak">
                        Start Break
                    </x-filament::button>
                    <x-filament::button color="danger" icon="heroicon-o-power" class="flex-1"
                        x-data
                        x-on:click="navigator.geolocation
                            ? navigator.geolocation.getCurrentPosition((p) => $wire.clockOut(p.coords.latitude, p.coords.longitude), () => $wire.clockOut(null, null), { timeout: 8000 })
                            : $wire.clockOut(null, null)">
                        Clock Out
                    </x-filament::button>
                @endif
            </div>

            <div class="flex justify-between gap-2">
                <a href="{{ \App\Filament\Resources\LeaveRequestResource::getUrl('create') }}" class="text-xs font-medium text-primary-600 hover:underline dark:text-primary-400">
                    Apply for leave
                </a>
                <a href="{{ \App\Filament\Pages\MyAttendance::getUrl() }}" class="text-xs font-medium text-primary-600 hover:underline dark:text-primary-400">
                    View my attendance history →
                </a>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
