<?php

namespace App\Providers\Filament;

use App\Filament\Pages\WhatsAppInbox;
use App\Filament\Resources\KnowledgeBaseResource\Pages\ListKnowledgeBases;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->font('Inter', url: asset('fonts/inter/inter.css'), provider: LocalFontProvider::class)
            ->maxContentWidth(MaxWidth::Full)
            ->spa()
            ->databaseTransactions()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn () => view('filament.admin-ui-styles'),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn () => view('filament.mobile-sidebar-navigation'),
            )
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn () => view('filament.resources.knowledge-base.table-styles'),
                scopes: [ListKnowledgeBases::class],
            )
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn () => view('filament.pages.whatsapp-inbox-styles'),
                scopes: [WhatsAppInbox::class],
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn () => view('filament.admin-livewire-lifecycle'),
            )
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => <<<'HTML'
                    <style>
                        @media (max-width: 1023px) {
                            .fi-sidebar {
                                max-width: calc(100vw - 3rem);
                                height: 100dvh;
                            }
                        }

                        .fi-wi-stats-overview-stat > .grid {
                            height: 100%;
                            grid-template-rows: auto auto 1fr;
                        }

                        .fi-wi-stats-overview-stat-label {
                            line-height: 1.35;
                        }

                        .fi-wi-stats-overview-stat-value {
                            line-height: 1;
                        }

                        .fi-wi-stats-overview-stat .fi-wi-stats-overview-stat-description {
                            min-width: 0;
                            line-height: 1.45;
                        }

                        .fi-wi-stats-overview-stat div:has(> .fi-wi-stats-overview-stat-description) {
                            display: grid;
                            grid-template-columns: minmax(0, 1fr) auto;
                            align-items: end;
                            column-gap: 0.75rem;
                            min-height: 2.6rem;
                        }

                        .fi-wi-stats-overview-stat div:has(> .fi-wi-stats-overview-stat-description) > .fi-wi-stats-overview-stat-description-icon {
                            align-self: end;
                            justify-self: end;
                            flex-shrink: 0;
                            width: 1.125rem;
                            height: 1.125rem;
                            margin-bottom: 0.125rem;
                        }
                    </style>
                HTML
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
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
