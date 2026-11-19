<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FileCaseResource;
use App\Models\WorkflowStage;
use App\Models\WorkflowTemplate;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * Files per stage for one workflow (picked in the widget's dropdown).
 * Clicking a bar opens the File Registry filtered to exactly that stage;
 * counts use the registry's own scoped query, so the bar length equals the
 * number of rows you land on.
 */
class FilesByStageChart extends ChartWidget
{
    protected static bool $isLazy = false;

    protected static ?string $heading = 'Case Pipeline — by Stage';

    protected static ?string $description = 'Click a bar to open those files.';

    protected static ?string $maxHeight = '400px';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->hasEffectivePermission('staff.manage') || $user->hasEffectivePermission('analytics.view'));
    }

    /** Workflow picker; the default template comes first. */
    protected function getFilters(): ?array
    {
        return WorkflowTemplate::where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name])
            ->all();
    }

    public function mount(): void
    {
        $this->filter ??= (string) (WorkflowTemplate::where('is_default', true)->value('id')
            ?? array_key_first($this->getFilters() ?? []));

        parent::mount();
    }

    protected function getData(): array
    {
        $stages = WorkflowStage::where('workflow_template_id', $this->filter)->orderBy('order')->get();

        $counts = FileCaseResource::getEloquentQuery()
            ->where('workflow_template_id', $this->filter)
            ->selectRaw('current_stage_id, count(*) as total')
            ->groupBy('current_stage_id')
            ->pluck('total', 'current_stage_id');

        return [
            'datasets' => [[
                'label' => 'Files',
                'data' => $stages->map(fn (WorkflowStage $s) => (int) ($counts[$s->id] ?? 0))->all(),
                'backgroundColor' => '#0B6E4F',
                'hoverBackgroundColor' => '#0E8C65',
                'borderRadius' => 6,
                // Read by the onClick handler below; travels with the data so
                // it stays correct when the workflow dropdown changes.
                'urls' => $stages->map(fn (WorkflowStage $s) => FileCaseResource::getUrl('index', [
                    'activeTab' => 'all',
                    'tableFilters' => ['current_stage_id' => ['value' => $s->id]],
                ]))->all(),
            ]],
            'labels' => $stages->pluck('name')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                indexAxis: 'y',
                plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
                onHover: (event, elements) => {
                    event.native.target.style.cursor = elements.length ? 'pointer' : 'default'
                },
                onClick: (event, elements, chart) => {
                    if (! elements.length) return
                    const { datasetIndex, index } = elements[0]
                    const url = chart.data.datasets[datasetIndex].urls?.[index]
                    if (url) window.location.href = url
                },
            }
        JS);
    }
}
