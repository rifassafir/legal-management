@php $sessions = $getRecord()->activeSessions(); @endphp

@if ($sessions->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">No active sessions.</p>
@else
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-gray-100 text-left text-xs uppercase text-gray-400 dark:border-gray-800">
                    <th class="py-2 pe-4">Last Active</th>
                    <th class="py-2 pe-4">IP Address</th>
                    <th class="py-2">Device / Browser</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sessions as $session)
                    @php $last = \Illuminate\Support\Carbon::createFromTimestamp($session->last_activity)->timezone(config('app.timezone')); @endphp
                    <tr class="border-b border-gray-50 dark:border-gray-800">
                        <td class="py-2 pe-4 whitespace-nowrap" title="{{ $last->format('d M Y, H:i:s') }}">
                            {{ $last->diffForHumans() }}
                            @if ($session->id === session()->getId())
                                <span class="ms-1 rounded-full bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-700 dark:bg-primary-900/30 dark:text-primary-400">this session</span>
                            @endif
                        </td>
                        <td class="py-2 pe-4 font-mono text-xs">{{ $session->ip_address ?? '—' }}</td>
                        <td class="py-2 text-xs text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Str::limit($session->user_agent, 90) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
