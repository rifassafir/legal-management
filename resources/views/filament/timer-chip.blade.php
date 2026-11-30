@php $entry = app(\App\Services\TaskTimer::class)->runningFor(auth()->user()); @endphp
@if ($entry && $entry->task)
    <a href="{{ \App\Filament\Resources\TaskResource::getUrl('view', ['record' => $entry->task]) }}"
       data-running-timer
       title="Timer running on: {{ $entry->task->title }}"
       class="ms-2 hidden max-w-[16rem] items-center gap-2 rounded-full bg-warning-50 px-3 py-1.5 text-xs font-medium text-warning-700 ring-1 ring-warning-600/20 hover:bg-warning-100 sm:inline-flex dark:bg-warning-400/10 dark:text-warning-400 dark:ring-warning-400/30"
       x-data="{ s: {{ $entry->task->activeSeconds() }}, fmt(n) { const h = Math.floor(n / 3600), m = Math.floor(n % 3600 / 60), x = n % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0'); } }"
       x-init="setInterval(() => s++, 1000)">
        <span class="relative flex h-2 w-2" aria-hidden="true">
            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-warning-500 opacity-75"></span>
            <span class="relative inline-flex h-2 w-2 rounded-full bg-warning-500"></span>
        </span>
        <span class="truncate">{{ $entry->task->title }}</span>
        <span class="tabular-nums" x-text="fmt(s)"></span>
    </a>
@endif
