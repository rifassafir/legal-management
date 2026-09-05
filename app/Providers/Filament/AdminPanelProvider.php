<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Filament\Support\Enums\MaxWidth;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('LexTrack Pro')
            // Filament ships pre-built CSS for its OWN components only. Any
            // Tailwind utility class we write ourselves (e.g. in
            // resources/views/filament/pages/role-permission-matrix.blade.php)
            // is invisible to that bundle and needs its own compiled theme —
            // hence this Vite entry. Build it with `npm install && npm run build`.
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->font('Plus Jakarta Sans')          // notably more "product" than default Inter fallback
            ->spa()                               // in-place page swaps instead of full reloads — biggest single "feels modern" win
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(MaxWidth::Full)
            ->colors([
                'primary' => Color::hex('#0B6E4F'),
                'secondary' => Color::hex('#6366F1'),   // new — indigo accent for visual hierarchy
                'danger' => Color::Red,
                'warning' => Color::Amber,
                'success' => Color::Emerald,
                'gray' => Color::Slate,                 // new — cooler neutral than Filament's default zinc
            ])
            ->darkMode(true) // dynamic dark/light theme switching, same as the web app
            ->navigationGroups([
                NavigationGroup::make('Case Management')->collapsed(false),
                NavigationGroup::make('People')->collapsed(false),
                NavigationGroup::make('Workflow Builder')->collapsed(true),
                NavigationGroup::make('Administration')->collapsed(true),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                \App\Filament\Widgets\DashboardStatsWidget::class,
                \App\Filament\Widgets\FilesByStageChart::class,
                \App\Filament\Widgets\TaskStatusChart::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
