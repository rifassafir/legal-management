@php
    use App\Services\AuditTrail;
    $changes = AuditTrail::changes($activity);
    $context = AuditTrail::context($activity);
@endphp

<dl class="grid grid-cols-3 gap-x-4 gap-y-2 text-sm">
    <dt class="text-gray-500 dark:text-gray-400">When</dt>
    <dd class="col-span-2">{{ $activity->created_at->format('d M Y, H:i:s') }}</dd>
    <dt class="text-gray-500 dark:text-gray-400">By</dt>
    <dd class="col-span-2">{{ $activity->causer?->name ?? 'System / guest' }}</dd>
    <dt class="text-gray-500 dark:text-gray-400">Record</dt>
    <dd class="col-span-2">{{ AuditTrail::subjectLabel($activity) }}</dd>
    @foreach ($context as $label => $value)
        <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
        <dd class="col-span-2 break-words">{{ $value }}</dd>
    @endforeach
    @if (! empty($activity->properties['user_agent']))
        <dt class="text-gray-500 dark:text-gray-400">Device</dt>
        <dd class="col-span-2 text-xs break-words">{{ $activity->properties['user_agent'] }}</dd>
    @endif
</dl>

@if ($changes)
    <table class="mt-4 w-full text-sm">
        <thead>
            <tr class="border-b border-gray-100 text-left text-xs uppercase text-gray-400 dark:border-gray-800">
                <th class="py-2 pe-3">Field</th><th class="py-2 pe-3">Before</th><th class="py-2">After</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($changes as $c)
                <tr class="border-b border-gray-50 dark:border-gray-800">
                    <td class="py-2 pe-3 font-medium">{{ $c['field'] }}</td>
                    <td class="py-2 pe-3 text-gray-500">{{ $c['old'] ?? '—' }}</td>
                    <td class="py-2">{{ $c['new'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
