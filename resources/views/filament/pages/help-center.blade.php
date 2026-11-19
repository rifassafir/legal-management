<x-filament-panels::page>
    {{-- Tours --}}
    <div class="grid gap-4 md:grid-cols-2">
        @foreach ($tours as $tour)
            @php $done = $state[$tour['id']]['status'] ?? null; @endphp
            <x-filament::section>
                <div class="flex h-full flex-col">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <x-filament::icon :icon="$tour['id'] === 'case-flow' ? 'heroicon-o-arrows-right-left' : 'heroicon-o-map'"
                                              class="h-6 w-6 text-primary-600 dark:text-primary-400" />
                            <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ $tour['title'] }}</h2>
                        </div>
                        @if ($done === 'completed')
                            <x-filament::badge color="success">Completed</x-filament::badge>
                        @elseif ($done === 'dismissed')
                            <x-filament::badge color="gray">Skipped</x-filament::badge>
                        @endif
                    </div>
                    <p class="mt-2 flex-1 text-sm text-gray-600 dark:text-gray-300">{{ $tour['description'] }}</p>
                    <div class="mt-4">
                        <x-filament::button icon="heroicon-o-play" x-data x-on:click="$dispatch('lex-tour-start', '{{ $tour['id'] }}')">
                            {{ $done ? 'Replay tour' : 'Start tour' }}
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endforeach
    </div>

    {{-- Role duties --}}
    <x-filament::section heading="Who does what" :description="'You are signed in as ' . $personaLabel . ' — your role is highlighted.'">
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach (\App\Filament\Pages\HelpCenter::roleDuties() as $key => [$label, $duties])
                <div @class([
                    'rounded-lg p-4 ring-1',
                    'bg-primary-50 ring-primary-200 dark:bg-primary-500/10 dark:ring-primary-500/30' => $key === $persona,
                    'ring-gray-950/5 dark:ring-white/10' => $key !== $persona,
                ])>
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">
                        {{ $label }}
                        @if ($key === $persona) <span class="text-xs font-medium text-primary-600 dark:text-primary-400">· you</span> @endif
                    </p>
                    <ul class="mt-2 list-disc space-y-1 ps-4 text-sm text-gray-600 dark:text-gray-300">
                        @foreach ($duties as $duty)
                            <li>{{ $duty }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    {{-- Case handling reference --}}
    <x-filament::section heading="Case handling & approvals — reference" description="The same flow the tour walks through, to read or print.">
        <ol class="list-decimal space-y-2 ps-5 text-sm text-gray-700 dark:text-gray-300">
            <li><strong>Open the file</strong> (Front Desk) — File Registry → New. Pick the <em>Workflow Template</em>; the file starts at its first stage with status <em>New</em>. The assigned advocate and paralegal are notified.</li>
            <li><strong>Work the stage</strong> — on the file page: assign <em>Tasks</em>, keep the <em>Document Checklist</em> current (send the <em>Pending list PDF</em> to the client), log <em>Appointments</em>.</li>
            <li><strong>Advance Stage</strong> — File Registry → row action. Review missing documents, choose the next stage, add a comment.
                <ul class="mt-1 list-disc ps-5">
                    <li>Ordinary stage: moves immediately; the file team is notified.</li>
                    <li>🔒 Gated stage: status becomes <em>Pending Approval</em>; everyone who can approve is notified.</li>
                </ul>
            </li>
            <li><strong>Decide</strong> (approver) — open the notification or the file's <em>Approval Trail</em>:
                <ul class="mt-1 list-disc ps-5">
                    <li><em>Approve</em> → the file moves; the requester and team are notified.</li>
                    <li><em>Reject</em> (reason required) → stays on its stage, status back to <em>On Track</em>.</li>
                    <li><em>Request Clarification</em> → status <em>Pending Clarification</em>; fix and advance again.</li>
                </ul>
            </li>
            <li><strong>Watch the clock</strong> — every stage visit is timed (<em>Time in Each Stage</em>); overrunning a stage's SLA raises an SLA-breach notification and dashboard alert.</li>
            <li><strong>Complete</strong> — reaching the final stage marks the file <em>Completed</em> with a completion date. Everything is in the file's <em>Audit Trail</em>.</li>
        </ol>

        <h3 class="mt-6 text-sm font-semibold text-gray-950 dark:text-white">Your workflows (live)</h3>
        <div class="mt-2 space-y-3 text-sm text-gray-700 dark:text-gray-300">
            @forelse ($templates as $template)
                <div class="rounded-lg p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                    {!! \App\Support\Tours\TourRegistry::workflowChainHtml($template) !!}
                </div>
            @empty
                <p>No active workflow templates.</p>
            @endforelse
        </div>
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">🔒 = approval gate. The role in brackets approves entry into that stage.</p>
    </x-filament::section>

    {{-- Leave reference --}}
    <x-filament::section heading="Leave approval — reference" collapsible collapsed>
        <ol class="list-decimal space-y-2 ps-5 text-sm text-gray-700 dark:text-gray-300">
            <li>Leave → <em>Apply for leave</em>. The form shows working days, the balance left afterwards, and who will approve.</li>
            <li>Approvers are notified and see it under <em>Awaiting My Approval</em>. Multi-level rules go level by level; a rejection at any level ends it.</li>
            <li>Approved days appear as <em>On Leave</em> in attendance. Cancel any time while pending, or before an approved leave starts.</li>
            <li>Routing: the most specific active rule applies — individual, then role, then everyone; with no rule, the reporting manager approves.</li>
        </ol>
    </x-filament::section>
</x-filament-panels::page>
