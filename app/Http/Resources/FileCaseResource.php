<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FileCaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'case_no' => $this->case_no,
            'client' => $this->whenLoaded('client', fn () => [
                'id' => $this->client->id,
                'name' => $this->client->name,
            ]),
            'property_type' => $this->property_type,
            'property_address' => $this->property_address,
            'priority' => $this->priority,
            'status' => $this->status,
            'current_stage' => $this->whenLoaded('currentStage', fn () => [
                'id' => $this->currentStage->id,
                'name' => $this->currentStage->name,
                'order' => $this->currentStage->order,
            ]),
            'template' => $this->whenLoaded('template', fn () => [
                'id' => $this->template->id,
                'name' => $this->template->name,
                'stages' => $this->template->stages->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name, 'order' => $s->order,
                ]),
            ]),
            'advocate' => $this->whenLoaded('advocate', fn () => $this->advocate?->only(['id', 'name'])),
            'paralegal' => $this->whenLoaded('paralegal', fn () => $this->paralegal?->only(['id', 'name'])),
            'notes' => $this->notes,
            'updated_at' => $this->updated_at,
        ];
    }
}
