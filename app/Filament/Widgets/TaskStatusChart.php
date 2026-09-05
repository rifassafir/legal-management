<?php

namespace App\Filament\Widgets;

use App\Models\Task;
use Filament\Widgets\ChartWidget;

class TaskStatusChart extends ChartWidget
{
    protected static bool $isLazy = false;

    protected static ?string $heading = 'Tasks by Status';
    protected int|string|array $columnSpan = 'half';
    protected static ?string $maxHeight = '400px';

    protected function getData(): array
    {
        $counts = Task::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'datasets' => [[
                'data' => [
                    $counts['Pending'] ?? 0,
                    $counts['In Progress'] ?? 0,
                    $counts['Completed'] ?? 0,
                ],
                'backgroundColor' => ['#9CA3AF', '#D3B463', '#3CB27E'],
            ]],
            'labels' => ['Pending', 'In Progress', 'Completed'],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
