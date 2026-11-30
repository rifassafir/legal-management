<?php

namespace App\Support\Tours;

use App\Filament\Pages\HelpCenter;
use App\Filament\Pages\MyAttendance;
use App\Filament\Pages\RolePermissionMatrix;
use App\Filament\Pages\StaffPerformance;
use App\Filament\Resources\AppointmentResource;
use App\Filament\Resources\AuditLogResource;
use App\Filament\Resources\FileCaseResource;
use App\Filament\Resources\FileCaseResource\RelationManagers;
use App\Filament\Resources\LeaveApprovalRuleResource;
use App\Filament\Resources\LeaveRequestResource;
use App\Filament\Resources\LeaveTypeResource;
use App\Filament\Resources\StaffAttendanceResource;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\WorkflowTemplateResource;
use App\Models\FileCase;
use App\Models\User;
use App\Models\WorkflowTemplate;

/**
 * Builds the guided tours for the signed-in user. Steps are filtered by the
 * user's permissions and worded for their role ("persona"), so a front-desk
 * executive, a paralegal, an approver and an administrator each get a tour
 * of the screens they actually use.
 *
 * A step is: url (page it lives on; the engine navigates there), target (CSS
 * selector to spotlight — the card is centred if it's missing), click
 * (selector clicked first, e.g. a relation tab), title, body (trusted HTML
 * built here; user data is escaped with e()).
 */
class TourRegistry
{
    public const KEYS = ['welcome', 'case-flow'];

    protected User $user;

    protected string $persona;

    public function __construct(?User $user = null)
    {
        $this->user = $user ?? auth()->user();
        $this->persona = static::personaFor($this->user);
    }

    public static function personaFor(User $user): string
    {
        $roles = $user->roles->pluck('name');

        return match (true) {
            $user->isSuperAdmin() => 'admin',
            $roles->contains('sub_admin'), $roles->contains('manager') => 'manager',
            $roles->contains('advocate') => 'advocate',
            $roles->contains('quality_check') => 'quality_check',
            $roles->contains('paralegal') => 'paralegal',
            $roles->contains('front_desk') => 'front_desk',
            default => 'staff',
        };
    }

    public static function personaLabel(string $persona): string
    {
        return [
            'admin' => 'Administrator', 'manager' => 'Manager / Sub-Admin', 'advocate' => 'Advocate',
            'quality_check' => 'Quality Check', 'paralegal' => 'Paralegal', 'front_desk' => 'Front Desk', 'staff' => 'Staff',
        ][$persona];
    }

    /** @return array<string, array{id:string, title:string, description:string, steps:array}> */
    public function all(): array
    {
        return array_filter([
            'welcome' => $this->welcomeTour(),
            'case-flow' => $this->can('files.view') ? $this->caseFlowTour() : null,
        ]);
    }

    public function persona(): string
    {
        return $this->persona;
    }

    protected function can(string $permission): bool
    {
        return $this->user->hasEffectivePermission($permission);
    }

    // ── Shared selectors ──────────────────────────────────────────────

    /** Any Livewire component by its class, e.g. widget(MyTasksWidget::class). */
    protected static function component(string $class): string
    {
        $name = app(\Livewire\Mechanisms\ComponentRegistry::class)->getName($class);

        return '[wire\\:snapshot*="\\"name\\":\\"'.$name.'\\""]';
    }

    protected static function navLink(string $url): string
    {
        return '.fi-sidebar-nav a[href="'.$url.'"]';
    }

    protected static function tableAction(string $name): string
    {
        return '[wire\\:click^="mountTableAction(\''.$name.'\'"]';
    }

    protected static function relationTab(string $relationManager): string
    {
        $index = array_search($relationManager, FileCaseResource::getRelations(), true);

        return '.fi-resource-relation-managers [wire\\:click="$set(\'activeRelationManager\', \''.$index.'\')"]';
    }

    protected static function step(?string $url, ?string $target, string $title, string $body, ?string $click = null): array
    {
        return compact('url', 'target', 'title', 'body', 'click');
    }

    // ── Tour 1: the application, per role ─────────────────────────────

    protected function welcomeTour(): array
    {
        $u = $this->user;
        $dash = filament()->getUrl();
        $isManager = $this->can('staff.manage') || $this->can('analytics.view');

        $intro = [
            'admin' => 'You have full access: cases, people, workflows, security and the audit log. This tour covers daily work first, then the admin screens.',
            'manager' => 'You oversee the team: assign work, approve stage moves and leave, and track performance. This tour shows where each of those lives.',
            'advocate' => 'You review files, approve gated workflow stages and can assign work to paralegals. This tour shows your queue and where approvals happen.',
            'quality_check' => 'You approve files at the Quality Check gate and send back anything that fails. This tour shows where those requests reach you.',
            'paralegal' => 'You work the files and tasks assigned to you, collect documents and move files to the next stage. This tour shows your daily screens.',
            'front_desk' => 'You open new files, record who sourced them and book client appointments. This tour shows where each of those happens.',
            'staff' => 'This tour shows the screens you will use every day.',
        ][$this->persona];

        $steps = [
            static::step($dash, null, 'Welcome, '.e($u->name).' 👋',
                '<p>'.$intro.'</p><p class="mt-2 text-xs opacity-75">Signed in as <strong>'.static::personaLabel($this->persona).'</strong>. Use <kbd>→</kbd> / <kbd>←</kbd> to move, <kbd>Esc</kbd> to leave. You can replay this from the <strong>?</strong> button any time.</p>'),

            static::step($dash, static::component(\App\Filament\Widgets\DashboardStatsWidget::class),
                $isManager ? 'Office at a glance' : 'Your workload',
                $isManager
                    ? 'Active files, files waiting on approval, SLA breaches and completions this month. <strong>Click any tile</strong> to open exactly those files.'
                    : 'Your open and overdue tasks, files you\'re on, and today\'s appointments. <strong>Click a tile</strong> to open that list.'),

            static::step($dash, static::component(\App\Filament\Widgets\AttendanceClockWidget::class), 'Attendance punch clock',
                'Pick Office / WFH / Field and <strong>Clock In</strong>. Use <strong>Start Break</strong> / <strong>End Break</strong> for breaks and <strong>Clock Out</strong> at the end of the day. <strong>Apply for leave</strong> is linked here too.'),

            static::step($dash, static::component(\App\Filament\Widgets\MyTasksWidget::class), 'My Tasks',
                'Only work assigned to <em>you</em>, overdue first. Click a task for its file, stage and history. ▶ starts the timer, ⏸ pauses it, ✓ completes. Starting another task pauses the current one automatically, so time is never counted twice.'),

            static::step($dash, '.fi-topbar-database-notifications-btn', 'Notifications',
                'The bell tells you when something needs <em>you</em>: a task assigned to you, a file moved to your stage, an approval waiting on you, or a decision on your request.'),

            static::step($dash, '.fi-global-search', 'Search everything',
                'Type a case number, client, property, advocate or file type to jump straight to a file.'),
        ];

        if ($this->can('files.view')) {
            $registry = FileCaseResource::getUrl('index');
            $steps[] = static::step($registry, '.fi-tabs', 'File Registry — status tabs',
                'Every file you can access, split by status: Active, Pending Approval, Pending Clarification, Completed. The number on each tab is the number of files in it.');
            $steps[] = static::step($registry, '.fi-ta-search-field', 'Find a file',
                'Search by case no., client, phone, property address, advocate, paralegal, file type or stage. Several words narrow it down — e.g. <em>Priya Hitech</em>.');

            if ($this->can('files.edit')) {
                $steps[] = static::step($registry, '.fi-header a[href="'.FileCaseResource::getUrl('create').'"]', 'Open a new file',
                    $this->persona === 'front_desk'
                        ? 'This is where you start: choose the client (or add a new one with <strong>+</strong> right there) and <strong>Workflow Template</strong>, record the sourcing channel and who sourced it, and assign the advocate / paralegal. The case number is generated on save.'
                        : 'Creates a file. The <strong>Workflow Template</strong> you pick decides which stages it will go through.');
                $steps[] = static::step($registry, static::tableAction('advance'), 'Advance Stage',
                    'Moves a file to its next stage through a short wizard. Some stages are <strong>approval gates</strong> — the <em>Case handling & approvals</em> tour explains them.');
            }
        }

        $steps[] = static::step(TaskResource::getUrl('index'), '.fi-tabs', 'Tasks',
            $this->user->canAssignTasks()
                ? 'Your tasks, tasks you assigned, the team\'s open work and anything unassigned. You can <strong>assign and reassign</strong> tasks to anyone; each change is logged with who did it.'
                : 'Your open tasks, overdue items and completed work. Tasks you create are assigned to you; ask a manager or advocate to reassign one.');

        if ($this->can('appointments.manage') || $this->can('files.view')) {
            $steps[] = static::step(AppointmentResource::getUrl('index'), '.fi-tabs', 'Appointments',
                'Upcoming and today\'s client visits — who sourced the file, the purpose, who\'s meeting the client. <strong>Mark Completed</strong> and note which documents actually arrived.');
        }

        $steps[] = static::step(LeaveRequestResource::getUrl('index'), '.fi-header', 'Leave',
            'Your balance per leave type and <strong>Apply for leave</strong>. The form shows the working days and exactly who will approve it.'
            .(\App\Models\LeaveRequest::query()->awaitingActionBy($u)->exists() || $isManager
                ? ' Requests waiting on you appear under <strong>Awaiting My Approval</strong>.'
                : ''));

        $steps[] = static::step(MyAttendance::getUrl(), null, 'My Attendance',
            'Your punch history for the last two weeks, breaks, hours worked and leave days — plus your leave balance.');

        if ($isManager) {
            $steps[] = static::step(StaffPerformance::getUrl(), null, 'Staff Performance',
                'Completion and on-time rates, task and file turnaround per person, and how long files spend in each stage against its SLA. Switch the period at the top.');
        }

        if ($this->can('staff.manage')) {
            $steps[] = static::step(StaffAttendanceResource::getUrl('index'), '.fi-ta-ctn', 'Staff Attendance',
                'Everyone\'s punches, work mode, location label, breaks and leave — filter by date, status or mode.');
            $steps[] = static::step(LeaveApprovalRuleResource::getUrl('index'), '.fi-ta-ctn', 'Leave approval rules',
                'Who approves leave, as a chain of levels — for everyone, a role, or one person. Use <strong>Check routing</strong> to see who approves for a given employee.');
            $steps[] = static::step(LeaveTypeResource::getUrl('index'), '.fi-ta-ctn', 'Leave types & allowances',
                'Days per year for each leave type, with overrides for a role or an individual.');
        }

        if ($this->user->isSuperAdmin()) {
            $steps[] = static::step(UserResource::getUrl('index'), '.fi-ta-ctn', 'Staff & Admins — security',
                'Create accounts and set roles and <strong>Reports To</strong>. The <strong>Security</strong> menu on each row resets passwords, signs people out of all devices, and suspends or reactivates accounts — always logged under your name.');
            $steps[] = static::step(AuditLogResource::getUrl('index'), '.fi-ta-ctn', 'Audit Log',
                'Read-only record of every change, approval, sign-in and security action. Nobody — admins included — can edit or delete it.');
            $steps[] = static::step(WorkflowTemplateResource::getUrl('index'), '.fi-ta-ctn', 'Workflow templates',
                'Define the stages a file goes through, each stage\'s SLA, and which role must approve entry into it.');
            $steps[] = static::step(RolePermissionMatrix::getUrl(), null, 'Roles & permissions',
                'Toggle what each role may do. Changes take effect on the next page load.');
        }

        $steps[] = static::step($dash, '[data-tour="help-button"]', 'Help is always here',
            'Replay this tour or take <strong>Case handling & approvals</strong> from the <strong>?</strong> button. Done — thanks for taking the tour!');

        return [
            'id' => 'welcome',
            'title' => 'Application tour — '.static::personaLabel($this->persona),
            'description' => 'The screens you use every day, in about '.max(2, (int) ceil(count($steps) / 6)).' minutes ('.count($steps).' steps).',
            'steps' => $steps,
        ];
    }

    // ── Tour 2: case handling & the approval flow ─────────────────────

    /** "Front Desk Intake → … → 🔒 Legal Review (advocate) → …" from the real default workflow. */
    public static function workflowChainHtml(?WorkflowTemplate $template = null): string
    {
        $template ??= WorkflowTemplate::where('is_default', true)->first() ?? WorkflowTemplate::first();
        if (! $template) {
            return '<em>No workflow template configured yet.</em>';
        }

        $gated = \App\Models\WorkflowTransition::where('workflow_template_id', $template->id)
            ->where('requires_approval', true)->pluck('to_stage_id')->all();

        $stages = $template->stages()->with('requiredRole')->get()->map(function ($s) use ($gated) {
            $label = e($s->name);

            return in_array($s->id, $gated, true)
                ? '<strong>🔒 '.$label.'</strong> <span class="opacity-75">('.e(str_replace('_', ' ', $s->requiredRole?->name ?? 'approver')).' approves)</span>'
                : $label;
        });

        return '<p class="text-xs uppercase tracking-wide opacity-60 mt-2">'.e($template->name).'</p><p>'.$stages->implode(' → ').'</p>';
    }

    protected function caseFlowTour(): array
    {
        $registry = FileCaseResource::getUrl('index');
        $approver = $this->can('files.approve');
        $sample = FileCaseResource::getEloquentQuery()->active()->latest('updated_at')->first()
            ?? FileCaseResource::getEloquentQuery()->latest('updated_at')->first();
        $fileUrl = $sample ? FileCaseResource::getUrl('view', ['record' => $sample]) : null;

        $steps = [
            static::step($registry, null, 'Case handling & approvals',
                '<p>Every file moves through the stages of its <strong>workflow template</strong>. Stages marked 🔒 are <strong>approval gates</strong>: the move only happens once someone with the named role approves it.</p>'
                .static::workflowChainHtml()),

            static::step($registry, $this->can('files.edit') ? '.fi-header a[href="'.FileCaseResource::getUrl('create').'"]' : '.fi-ta-ctn',
                '1 · A file is opened',
                'Front Desk creates the file: client (new clients are added with <strong>+</strong> on the same form), <strong>Workflow Template</strong>, property, loan details (optional), sourcing, priority, and the advocate and paralegal. It starts at the template\'s first stage with status <em>New</em>. Whoever is assigned is notified.'),
        ];

        if ($sample) {
            $ref = 'e.g. <strong>'.e($sample->case_no).'</strong>';
            $steps[] = static::step($fileUrl, '[data-tour="case-summary"]', '2 · The file page',
                "Current stage, status and how long it has been there ({$ref}). Everything about one file lives on this page.");
            $steps[] = static::step($fileUrl, '.fi-resource-relation-managers', '3 · Work the stage: tasks',
                'Break the stage into tasks and assign each to one person. They get a notification and see it under <em>My Tasks</em>.',
                click: static::relationTab(RelationManagers\TasksRelationManager::class));
            $steps[] = static::step($fileUrl, '.fi-resource-relation-managers', '4 · Collect documents',
                'The document checklist. Tick items as they arrive; <strong>Pending list PDF</strong> gives the client a clean list of what\'s still missing.',
                click: static::relationTab(RelationManagers\DocumentsRelationManager::class));
            $steps[] = static::step($fileUrl, '.fi-resource-relation-managers', '5 · Client appointments',
                'Every visit, partial drop-off or discussion is its own entry, so the full history stays visible.',
                click: static::relationTab(RelationManagers\AppointmentsRelationManager::class));
        }

        if ($this->can('files.edit')) {
            $steps[] = static::step($registry, static::tableAction('advance'), '6 · Move it on: Advance Stage',
                'A three-step wizard: <strong>Review</strong> (missing documents flagged) → <strong>Destination</strong> (the allowed next stages) → <strong>Confirm</strong> with a comment.<br>'
                .'• Ordinary stage → moves immediately; the file team is notified.<br>'
                .'• 🔒 gated stage → status becomes <em>Pending Approval</em> and the approvers are notified.');
        }

        $steps[] = static::step($registry, '.fi-topbar-database-notifications-btn', '7 · Approvers are notified',
            $approver
                ? 'When a file needs <em>your</em> approval, you get an <strong>Approval needed</strong> notification here with a <strong>Review</strong> button that opens the file\'s Approval Trail.'
                : 'Everyone who can approve that gate gets an <strong>Approval needed</strong> notification. You\'ll be notified here when they decide.');

        if ($sample) {
            $steps[] = static::step($fileUrl, '.fi-resource-relation-managers', '8 · Approve, reject or ask for clarification',
                ($approver
                    ? 'In <strong>Approval Trail</strong>, pending requests have three buttons:<br>'
                    : 'In <strong>Approval Trail</strong> the approver chooses:<br>')
                .'• <strong>Approve</strong> → the file moves to the stage.<br>'
                .'• <strong>Reject</strong> (reason required) → stays put, back to <em>On Track</em>.<br>'
                .'• <strong>Request Clarification</strong> → status <em>Pending Clarification</em>; the requester and file team are notified to fix it and resubmit.',
                click: static::relationTab(RelationManagers\ApprovalsRelationManager::class));
            $steps[] = static::step($fileUrl, '.fi-resource-relation-managers', '9 · Time in each stage',
                'Every stage visit is timed automatically. Staying past a stage\'s SLA raises an <strong>SLA breach</strong> notification and shows on the dashboard.',
                click: static::relationTab(RelationManagers\StageHistoryRelationManager::class));
            $steps[] = static::step($fileUrl, '[data-tour="audit-trail"]', '10 · Full audit trail',
                'Who changed what and when — stage moves, approvals, task and document changes, exports. Read-only.');
        }

        $steps[] = static::step($registry, '.fi-tabs', '11 · Completion',
            'Reaching the final stage marks the file <em>Completed</em> and records the completion date — this feeds turnaround figures in Staff Performance. Find finished files under the <strong>Completed</strong> tab.');

        $steps[] = static::step($registry, null, 'Who does what',
            '<ul class="list-disc ps-4 space-y-1">'
            .'<li><strong>Front Desk</strong> — opens files, books appointments.</li>'
            .'<li><strong>Paralegal</strong> — documents, tasks, advances ordinary stages.</li>'
            .'<li><strong>Advocate</strong> — reviews, approves legal gates, assigns work.</li>'
            .'<li><strong>Quality Check</strong> — approves or returns files at QC.</li>'
            .'<li><strong>Manager</strong> — oversees, approves, reassigns, tracks SLAs.</li>'
            .'</ul><p class="mt-2">That\'s the whole flow. Replay it any time from <strong>?</strong>.</p>');

        return [
            'id' => 'case-flow',
            'title' => 'Case handling & approvals',
            'description' => 'How a file moves from intake to completion, where approval gates sit and who acts at each step ('.count($steps).' steps).',
            'steps' => $steps,
        ];
    }
}
