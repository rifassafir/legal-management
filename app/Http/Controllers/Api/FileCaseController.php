<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FileCaseResource;
use App\Models\FileCase;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowTransition;
use App\Services\WorkflowEngine;
use Illuminate\Http\Request;

class FileCaseController extends Controller
{
    public function __construct(protected WorkflowEngine $engine) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', FileCase::class);

        $query = FileCase::query()->with(['client', 'currentStage', 'advocate']);

        if ($request->user()->isScoped()) {
            $query->whereIn('branch_id', $request->user()->scopedBranchIds());
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return FileCaseResource::collection(
            $query->latest('updated_at')->paginate($request->integer('per_page', 20))
        );
    }

    public function show(Request $request, FileCase $fileCase)
    {
        $this->authorize('view', $fileCase);

        return new FileCaseResource(
            $fileCase->load(['client', 'currentStage', 'template.stages', 'advocate', 'paralegal', 'documents', 'approvals.approver'])
        );
    }

    public function store(Request $request)
    {
        $this->authorize('create', FileCase::class);

        $data = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'workflow_template_id' => ['required', 'exists:workflow_templates,id'],
            'property_type' => ['required', 'string'],
            'property_address' => ['nullable', 'string'],
            'district' => ['nullable', 'string'],
            'pincode' => ['nullable', 'string'],
            'bank_name' => ['nullable', 'string'],
            'loan_amount' => ['nullable', 'numeric'],
            'priority' => ['nullable', 'in:Low,Medium,High'],
            'advocate_id' => ['nullable', 'exists:users,id'],
            'paralegal_id' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $template = WorkflowTemplate::findOrFail($data['workflow_template_id']);

        $fileCase = FileCase::create(array_merge($data, [
            'case_no' => 'LXT-'.now()->format('Y').'-'.str_pad((string) (FileCase::count() + 1), 4, '0', STR_PAD_LEFT),
            'current_stage_id' => $template->firstStage()->id,
            'status' => 'New',
            'branch_id' => $request->user()->branch_id,
            'created_by' => $request->user()->id,
            'stage_entered_at' => now(),
        ]));

        return new FileCaseResource($fileCase->load(['client', 'currentStage']));
    }

    /**
     * The single most important API endpoint in the system: attempts to
     * move a file along a named transition. Returns either the updated file
     * (transition applied immediately) or a pending approval object.
     */
    public function transition(Request $request, FileCase $fileCase)
    {
        $this->authorize('update', $fileCase);

        $data = $request->validate([
            'transition_id' => ['required', 'exists:workflow_transitions,id'],
        ]);

        $transition = WorkflowTransition::findOrFail($data['transition_id']);
        $result = $this->engine->requestTransition($fileCase, $transition, $request->user());

        return $result instanceof FileCase
            ? new FileCaseResource($result->load('currentStage'))
            : response()->json(['message' => 'Approval requested.', 'approval_id' => $result->id], 202);
    }
}
