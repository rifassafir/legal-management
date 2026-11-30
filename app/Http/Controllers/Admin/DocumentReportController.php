<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FileCase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Client-ready document list for one file — "what's still pending" (default)
 * or the full checklist — rendered as an A4 print layout. The browser's
 * "Save as PDF" turns it into the PDF the client receives.
 *
 * Swapping to a server-generated PDF download later is one line: render the
 * same view through barryvdh/laravel-dompdf (Pdf::loadView(...)->download())
 * once that package is installed.
 */
class DocumentReportController extends Controller
{
    public function __invoke(Request $request, FileCase $fileCase)
    {
        $this->authorize('view', $fileCase);

        $scope = $request->query('scope') === 'all' ? 'all' : 'pending';

        $fileCase->load(['client', 'currentStage', 'template', 'advocate', 'paralegal', 'caseWorker.roles', 'branch']);

        $documents = $fileCase->documents()->orderBy('is_received')->orderBy('name')->get();
        $pending = $documents->where('is_received', false)->values();
        $received = $documents->where('is_received', true)->values();

        // Next booked visit, so the client knows when to bring the documents.
        $nextAppointment = $fileCase->appointments()
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', now())
            ->orderBy('scheduled_at')
            ->with('staff')
            ->first();

        activity('document')
            ->performedOn($fileCase)
            ->causedBy($request->user())
            ->event('document_list_exported')
            ->withProperties(['scope' => $scope, 'pending_count' => $pending->count(), 'ip' => $request->ip()])
            ->log($scope === 'all' ? 'Exported full document checklist' : 'Exported pending documents list');

        return response()->view('reports.document-list', [
            'file' => $fileCase,
            'scope' => $scope,
            'pending' => $pending,
            'received' => $received,
            'nextAppointment' => $nextAppointment,
            'generatedBy' => $request->user(),
            'generatedAt' => now(),
            'autoPrint' => $request->boolean('print'),
            'pdfFilename' => Str::slug($fileCase->case_no.'-'.($scope === 'all' ? 'document-checklist' : 'pending-documents').'-'.now()->format('Y-m-d')),
        ]);
    }
}
