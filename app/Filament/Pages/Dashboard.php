<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * Three-column dashboard: stat tiles across the top, then the attendance
 * punch clock beside "My Tasks", then (for managers) office-wide charts.
 */
class Dashboard extends BaseDashboard
{
    public function getColumns(): int|string|array
    {
        return ['md' => 2, 'xl' => 3];
    }
}
