@php
    use App\Services\AuditTrail;

    $record = $getRecord();
    $source = $source ?? 'subject';

    $activities = match ($source) {
        'file' => AuditTrail::forFileCase($record),
        'causer' => AuditTrail::byCauser($record),
        default => AuditTrail::forSubject($record),
    };

    $eventColor = fn (?string $event) => match (true) {
        in_array($event, ['created', 'login', 'approval_approved', 'stage_moved'], true) => 'bg-emerald-500',
        in_array($event, ['deleted', 'login_failed', 'approval_rejected', 'sessions_terminated', 'account_suspended'], true) => 'bg-rose-500',
        in_array($event, ['password_changed', 'approval_requested', 'approval_clarification_requested', 'task_reassigned'], true) => 'bg-amber-500',
        default => 'bg-sky-500',
    };
@endphp

<div class="text-sm">
    @if ($activities->isEmpty())
        <p class="text-gray-500 dark:text-gray-400">No recorded activity yet.</p>
    @else
        <ol class="relative border-s border-gray-200 dark:border-gray-700 ms-2">
            @foreach ($activities as $activity)
                @php
                    $changes = AuditTrail::changes($activity);
                    $context = AuditTrail::context($activity);
                @endphp
                <li class="mb-4 ms-4">
                    <span class="absolute -start-1.5 mt-1.5 h-3 w-3 rounded-full border-2 border-white dark:border-gray-900 {{ $eventColor($activity->event) }}"></span>

                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <span class="font-semibold text-gray-950 dark:text-white">{{ AuditTrail::headline($activity) }}</span>
                        @if ($source !== 'subject')
                            <span class="text-gray-500 dark:text-gray-400">{{ AuditTrail::subjectLabel($activity) }}</span>
                        @endif
                    </div>

                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        @if ($source !== 'causer')
                            by <span class="font-medium text-gray-700 dark:text-gray-300">{{ $activity->causer?->name ?? 'System' }}</span> ·
                        @endif
                        <time datetime="{{ $activity->created_at->toIso8601String() }}" title="{{ $activity->created_at->format('d M Y, H:i:s') }}">
                            {{ $activity->created_at->format('d M Y, H:i') }} ({{ $activity->created_at->diffForHumans() }})
                        </time>
                    </div>

                    @if ($changes)
                        <ul class="mt-1 space-y-0.5 text-xs text-gray-600 dark:text-gray-300">
                            @foreach ($changes as $change)
                                <li>
                                    <span class="font-medium">{{ $change['field'] }}:</span>
                                    @if ($change['old'] !== null && $activity->event !== 'created')
                                        <span class="line-through text-gray-400">{{ $change['old'] }}</span> →
                                    @endif
                                    <span>{{ $change['new'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($context)
                        <ul class="mt-1 space-y-0.5 text-xs text-gray-600 dark:text-gray-300">
                            @foreach ($context as $label => $value)
                                <li><span class="font-medium">{{ $label }}:</span> {{ $value }}</li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
