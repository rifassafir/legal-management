# LexTrack Pro — Laravel API + Dynamic Admin Panel

This is the backend for the LexTrack Pro property-legal-management platform:
a Laravel 11 API with a **Filament admin panel** wired to a fully dynamic
role/permission system and a configurable, database-driven approval
workflow engine — the real implementation of the architecture blueprint
delivered earlier in this conversation.

## ⚠️ Before you start

This project was assembled in a sandboxed environment with **no access to
Packagist** (Composer's package registry), so `vendor/` could not be
installed and the app could not be booted, migrated, or lint-tested with
`artisan` here. Every file was written by hand against the real Laravel 11 /
Filament 3 / Spatie Permission APIs, but **you must run `composer install`
yourself** on a machine with normal internet access before anything will
run. Do that first — it's the only missing step.

## What's included

```
app/
  Models/                  User, Branch, Client, WorkflowTemplate, WorkflowStage,
                            WorkflowTransition, FileCase, FileDocument,
                            FileApproval, StageSlaBreach, Task, StaffAttendance
  Services/WorkflowEngine.php   Core transition/approval/SLA logic
  Policies/FileCasePolicy.php   Permission + sub-admin scope enforcement
  Filament/
    Resources/              FileCaseResource (wizard-based approval flow),
                             UserResource, ClientResource, TaskResource,
                             BranchResource, WorkflowTemplateResource,
                             StaffAttendanceResource (org-wide oversight)
    Pages/                  RolePermissionMatrix (live role<->permission grid),
                             MyAttendance (personal punch clock),
                             StaffPerformance (workload/completion rollup)
    Widgets/                 DashboardStatsWidget, FilesByStageChart,
                              TaskStatusChart, AttendanceSummaryWidget
    Support/ScopesToCurrentUser.php Row-level security trait
  Http/Controllers/Api/     AuthController, FileCaseController, ApprovalController
database/
  migrations/                Branches, users+org columns, roles/permissions,
                              sub-admin scopes, clients, workflow engine tables,
                              file cases/documents, approvals/SLA, tasks,
                              staff_attendances, activity log
  seeders/                    RolesAndPermissionsSeeder, WorkflowTemplateSeeder
                               (recreates the reference app's 6-stage lifecycle
                               as DATA), DemoDataSeeder (incl. 2 weeks of sample
                               attendance + varied task due dates)
routes/api.php                Sanctum-protected JSON API for React web + React Native
```

### Wizard-based approval flow

`FileCaseResource`'s "Advance Stage" action is now a 3-step Filament Wizard
instead of a single dropdown:

1. **Review** — read-only snapshot of documents received vs. missing for
   this file, so nobody advances a file blind.
2. **Destination** — pick from whatever transitions actually exist for the
   file's current stage (pulled live from `workflow_transitions`), with a
   helper note telling you up front whether this move needs approval and
   from which role.
3. **Confirm** — an optional comment that lands directly in that file's
   Approval Trail tab.

This is driven entirely by the same `WorkflowEngine` service from before —
the wizard is a UI layer on top, not new business logic.

### Staff attendance (punch clock)

- **My Attendance** (every staff member's own page) — Clock In selects a
  work mode (Office / WFH / Field) and captures browser geolocation via
  `navigator.geolocation`; Clock Out captures location again and computes
  hours worked. A live clock and a 14-day personal history table are on the
  same screen.
- **Staff Attendance (All)** (Admin/Manager/Sub-Admin only, gated by the
  `staff.manage` permission) — every punch record across the team, filterable
  by work mode/status/date range, plus a Present/Late/Absent-today summary
  widget. Respects sub-admin branch scoping like everything else.

### Staff performance

**Staff Performance** page (gated by `staff.manage` or `analytics.view`)
rolls up, per staff member: files assigned vs. completed, tasks assigned/
pending/overdue, a completion-rate bar, and average file turnaround in days
— all computed live from existing `FileCase`/`Task` rows, no separate
tracking table to keep in sync.

### Analytics

The main dashboard now has: a 4-stat overview (active files, awaiting
approval, SLA breaches, completed this month), a bar chart of files by
pipeline stage, and a donut chart of tasks by status — all Filament
`ChartWidget`s reading live data, replacing the reference app's static
Chart.js mockups.


## Setup

```bash
composer install

cp .env.example .env
php artisan key:generate

# SQLite is the default for quick local setup - swap DB_* in .env for MySQL/Postgres in production
touch database/database.sqlite

php artisan migrate --seed

php artisan storage:link

# --- Styles: Filament ships pre-built CSS, but only for ITS OWN components.
# The custom Roles & Permission Matrix page (and any other custom Blade view
# you add) uses plain Tailwind utility classes that aren't in that bundle,
# so they render unstyled until you compile your own theme through Vite:
npm install
npm run build       # or `npm run dev` while you're actively working on it

php artisan serve
```

If admin panel pages other than the Roles & Permission Matrix look unstyled
too, that's a different, more common issue — run:

```bash
php artisan filament:assets   # re-publishes Filament's own compiled CSS/JS
php artisan optimize:clear    # clears cached config/views that can mask asset changes
```

and confirm `APP_URL` in `.env` matches the address you're actually visiting
(e.g. `http://localhost:8000`), since Filament's asset URLs are built from it.

Visit `http://localhost:8000/admin` and log in with one of the seeded
accounts (password for all is `password`):

| Email                        | Role                          |
|-------------------------------|-------------------------------|
| admin@lextrack.test           | Administrator (full access)   |
| subadmin.hyd@lextrack.test    | Sub-Admin, scoped to Hyderabad branch only |
| manager@lextrack.test         | Manager                       |
| frontdesk@lextrack.test       | Front Desk Executive          |
| advocate@lextrack.test        | Senior Advocate               |
| paralegal@lextrack.test       | Paralegal / Staff              |
| qc@lextrack.test              | Quality Check (QC)            |

## Try the dynamic parts

1. **Admin > Workflow Builder > Workflow Templates** - open "Standard
   Residential Legal Opinion," click into Stages, and reorder or add a new
   stage. This is the exact configurable engine described in Section 5 of
   the architecture blueprint - no code change needed.
2. **Admin > Administration > Roles & Permissions** - toggle a permission
   cell for any role, or create a brand-new role. Log out and back in as a
   user with that role to see the sidebar/permissions update immediately.
3. **File Registry > open a file > "Advance Stage"** - moves the file along
   whatever transitions exist for its workflow template. Transitions marked
   `requires_approval` create a pending approval instead of moving the file;
   go to the **Approval Trail** tab to Approve / Reject / Request
   Clarification.
4. Log in as `subadmin.hyd@lextrack.test` and confirm you only see the
   Hyderabad file and client - that's the `sub_admin_scopes` row being
   enforced by `ScopesToCurrentUser` at the query layer, not just hidden in
   the UI.

## API for the React web / React Native apps

All endpoints are under `/api/v1` and protected by Laravel Sanctum
(`routes/api.php`). Key ones:

- `POST /api/v1/auth/login` - token login for React Native / third-party clients
- `GET /api/v1/me` - current user + effective permissions (drives client-side nav)
- `GET/POST /api/v1/files`, `GET /api/v1/files/{id}`
- `POST /api/v1/files/{id}/transition` - attempt a stage move
- `GET /api/v1/approvals/pending`, `POST /api/v1/approvals/{id}/decide`

The React web app should use Sanctum's stateful SPA/cookie flow (already
configured in `config/sanctum.php` / `config/cors.php` for
`localhost:3000` and `localhost:5173` - update `SANCTUM_STATEFUL_DOMAINS`
and `CORS_ALLOWED_ORIGINS` in `.env` for your real domains). React Native
should use the `device_name` + bearer-token flow from `AuthController::login`.

## Bank loan verification workflow (added on the client's transcript)

A second, more detailed workflow template ships alongside the original
demo one, built directly from the client's own narrative about how a file
moves through the office. It's seeded as the **default** template, so new
files use it unless another template is picked:

**Front Desk Intake → Advocate Document Review → Paralegal Processing →
Legal Review (requires Advocate approval) → Quality Check (requires QC
approval) → Bank Submission/Printing (requires Manager approval) →
Completed** — with a "Return — Failed QC" path back to Paralegal Processing.

New pieces added to support this:

- **Front Desk** and **Quality Check (QC)** roles, on top of the existing
  Admin/Sub-Admin/Manager/Advocate/Paralegal/Client set.
- **Loan intake fields** on `FileCase`: `loan_type` (Housing, Purchase,
  Mortgage, Loan Against Property, Top-up, Takeover, Supplementary),
  `sourcing_channel`, `sourced_by`, and `front_desk_user_id` — the exact
  fields the front desk executive logs when a file first arrives.
- **`appointments` table + `AppointmentsRelationManager`** — a file can have
  *any number* of appointments (not one "next appointment" field), matching
  "sometimes two documents or five documents might have been asked, but
  only two documents came... an appointment is given for another day."
  Each one tracks documents expected vs. documents actually received.
- **`file_stage_histories` table**, written automatically by `WorkflowEngine`
  on every transition (open a row on entry, close it with a computed
  `duration_minutes` on exit). This is the direct answer to "how many hours
  are spent on each file" — visible per-file in the new **Time in Each
  Stage** tab, and rolled up per-person in **Staff Performance** as
  "Avg. Hrs/Stage."
- **Staff Performance** now also reports hands-on hours per stage per
  person, not just file/task counts.

Everything else — dynamic roles, sub-admin branch scoping, the wizard-based
approval flow, attendance punch clock, dashboard analytics — applies to this
workflow exactly as it did to the original one, since it's all
data-driven off the same `WorkflowTemplate`/`WorkflowStage` engine.

## What to build next

- `resources/` for tasks/appointments/analytics beyond what's scaffolded here
  (follow the same Resource pattern as `FileCaseResource`)
- Notification listeners on the workflow engine's approval/transition events
  (SMS/WhatsApp/email - see Section 10 of the architecture blueprint)
- `php artisan schedule` entry calling `WorkflowEngine::checkSlaBreaches()`
- The React web app and React Native app themselves, consuming this API
  (see `dashboard_prototype.html` delivered earlier for the intended look
  and the dynamic-role/theme interaction model to replicate in React)
- Tests (Pest) around `WorkflowEngine` and `FileCasePolicy` - these two
  classes carry all the business-critical logic and are the highest-value
  place to add coverage first
