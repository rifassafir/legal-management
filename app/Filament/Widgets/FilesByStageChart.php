<?php

namespace App\Filament\Widgets;

use App\Models\WorkflowStage;
use Filament\Widgets\ChartWidget;

class FilesByStageChart extends ChartWidget
{
    protected static bool $isLazy = false;

    protected static ?string $heading = 'Case Pipeline — by Stage';
    protected static ?string $maxHeight = '400px';
    protected int|string|array $columnSpan = 'half';

    protected function getData(): array
    {
        $stages = WorkflowStage::withCount('fileCases')
            ->whereHas('template', fn ($q) => $q->where('is_default', true))
            ->orderBy('order')
            ->get();

        return [
            'datasets' => [[
                'label' => 'Files',
                'data' => $stages->pluck('file_cases_count'),
                'backgroundColor' => '#0B6E4F',
                'borderRadius' => 6,
            ]],
            'labels' => $stages->pluck('name'),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
            ],
        ];
    }
}
