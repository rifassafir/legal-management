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
use Filament\View\PanelsRenderHook;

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
            // Bell icon in the top bar: new tasks, approvals waiting on you,
            // files moved to your stage, etc. (see App\Services\Notifier).
            ->databaseNotifications(isLazy: false) // rendered with the page so the tour (and users) see it immediately
            ->databaseNotificationsPolling('30s')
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
                NavigationGroup::make('Leave')->collapsed(false),
                NavigationGroup::make('Workflow Builder')->collapsed(true),
                NavigationGroup::make('Administration')->collapsed(true),
                NavigationGroup::make('Security')->collapsed(true),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            // Custom 3-column dashboard (App\Filament\Pages\Dashboard) is auto-discovered above.
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            // All widgets in app/Filament/Widgets are discovered; each one's
            // canView() decides who sees it and $sort decides the order.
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
            // Panel-authenticated, non-Livewire routes (same login/session as
            // the panel). Name: filament.admin.files.documents-report
            ->authenticatedRoutes(function () {
                \Illuminate\Support\Facades\Route::get(
                    'files/{fileCase}/documents-report',
                    \App\Http\Controllers\Admin\DocumentReportController::class,
                )->name('files.documents-report');
                \Illuminate\Support\Facades\Route::post(
                    'tours/{tour}/state',
                    \App\Http\Controllers\Admin\TourStateController::class,
                )->name('tours.state');
            })
            // Guided tours: engine script in <head> (survives SPA navigation),
            // host component at the end of <body>, "?" button in the top bar.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => auth()->check() ? view('filament.tour.script') : '')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => auth()->check() ? view('filament.tour.host') : '')
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => auth()->check() ? view('filament.timer-chip') : '')
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => auth()->check() ? view('filament.tour.help-button') : '')
            ->userMenuItems([
                \Filament\Navigation\MenuItem::make()->label('Help & guided tours')->icon('heroicon-o-question-mark-circle')
                    ->url(fn () => \App\Filament\Pages\HelpCenter::getUrl()),
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
