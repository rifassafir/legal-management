<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FileApproval;
use App\Services\WorkflowEngine;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function __construct(protected WorkflowEngine $engine) {}

    /**
     * Approvals awaiting action from the logged-in user's role — powers
     * the "Approvals" badge/queue in both the web and mobile apps.
     */
    public function pending(Request $request)
    {
        $user = $request->user();

        $query = FileApproval::query()
            ->where('decision', 'pending')
            ->with(['fileCase.client', 'stage', 'requester']);

        if ($user->isScoped()) {
            $query->whereHas('fileCase', fn ($q) => $q->whereIn('branch_id', $user->scopedBranchIds()));
        }

        return $query->latest()->paginate($request->integer('per_page', 20));
    }

    public function decide(Request $request, FileApproval $approval)
    {
        $this->authorize('approve', $approval->fileCase);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected,clarification_requested'],
            'comment' => ['nullable', 'string'],
        ]);

        $file = $this->engine->decide($approval, $data['decision'], $request->user(), $data['comment'] ?? null);

        return response()->json(['message' => 'Decision recorded.', 'file' => $file->only(['id', 'status', 'current_stage_id'])]);
    }
}
