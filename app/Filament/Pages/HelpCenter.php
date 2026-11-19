<?php

namespace App\Filament\Pages;

use App\Models\WorkflowTemplate;
use App\Support\Tours\TourRegistry;
use Filament\Pages\Page;

/**
 * Start / replay the guided tours and read the written reference: what your
 * role does, every workflow's stages and approval gates (from live data),
 * and how leave approval works.
 */
class HelpCenter extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?string $navigationLabel = 'Help & Guided Tours';

    protected static ?string $title = 'Help & Guided Tours';

    protected static ?string $slug = 'help';

    protected static ?int $navigationSort = 100;

    protected static string $view = 'filament.pages.help-center';

    public function getViewData(): array
    {
        $registry = new TourRegistry(auth()->user());

        return [
            'tours' => $registry->all(),
            'persona' => $registry->persona(),
            'personaLabel' => TourRegistry::personaLabel($registry->persona()),
            'state' => auth()->user()->tour_state ?? [],
            'templates' => WorkflowTemplate::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ];
    }

    /** What each role is responsible for — shown with the reader's own role highlighted. */
    public static function roleDuties(): array
    {
        return [
            'front_desk' => ['Front Desk', [
                'Open new files: client, workflow template, property, loan (if any), sourcing channel and sourced-by.',
                'Assign the advocate and paralegal at intake.',
                'Book and update client appointments; record documents received.',
            ]],
            'paralegal' => ['Paralegal', [
                'Work the tasks under My Tasks; start and complete them.',
                'Keep the document checklist current; send clients the Pending list PDF.',
                'Advance files through ordinary stages; request approval at gated ones.',
            ]],
            'advocate' => ['Advocate', [
                'Review files and approve the legal gates assigned to your role.',
                'Reject with a reason, or request clarification when something is missing.',
                'Assign and reassign tasks to the team.',
            ]],
            'quality_check' => ['Quality Check', [
                'Approve files at the Quality Check gate.',
                'Return failed files to processing with a comment.',
            ]],
            'manager' => ['Manager / Sub-Admin', [
                'Oversee the registry, SLA breaches and staff performance.',
                'Approve gated stages and leave; reassign work.',
                'Set up leave types, allowances and approval rules; manage staff accounts.',
            ]],
            'admin' => ['Administrator', [
                'Everything a manager can do, across all branches.',
                'Workflow templates, roles & permissions.',
                'Account security (password resets, sign-out, suspension) and the read-only audit log.',
            ]],
        ];
    }
}
