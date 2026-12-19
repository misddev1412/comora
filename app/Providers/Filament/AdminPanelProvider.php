<?php

namespace App\Providers\Filament;

use App\Admin\AdminAppearance;
use App\Filament\ActionIcons;
use App\Filament\AvatarProviders\InitialsAvatar;
use App\Filament\Pages\AccountActivities;
use App\Filament\Pages\AdminThemeBuilder;
use App\Filament\Pages\AdminThemePreview;
use App\Filament\Pages\ManageStorefrontMenus;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\PaymentReconciliation;
use App\Filament\Pages\StorefrontAppearance;
use App\Filament\Pages\StorefrontContacts;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        ActionIcons::register();

        Table::configureUsing(function (Table $table): void {
            $table->enforcePaginationPageOptions();

            $table->modifyUngroupedRecordActionsUsing(function (Action $action): void {
                $action->iconButton();

                if (! $action->hasTooltip()) {
                    $action->tooltip(fn (Action $action) => $action->getLabel());
                }

                if (in_array($action->getName(), ['edit', 'view', 'download'], true)) {
                    $action->defaultColor('gray');
                }
            });
        });
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('')
            ->brandName(fn () => app(AdminAppearance::class)->settings['brand'])
            ->brandLogo(fn () => view('filament.partials.brand'))
            ->brandLogoHeight('2.5rem')
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->login()
            ->defaultThemeMode(ThemeMode::Light)
            ->profile(isSimple: false)
            ->spa()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchDebounce('300ms')
            ->colors(fn () => [
                'primary' => AdminAppearance::primaryPalette(app(AdminAppearance::class)->settings['accent']),
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn () => view('filament.partials.theme'))
            ->navigationGroups(['Vận hành', 'Danh mục', 'Nội dung', 'Cài đặt'])
            ->sidebarWidth('16rem')
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->pages([OperationsDashboard::class, StorefrontAppearance::class, StorefrontContacts::class, ManageStorefrontMenus::class, AdminThemeBuilder::class, AdminThemePreview::class, AccountActivities::class, PaymentReconciliation::class])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class], isPersistent: true);
    }
}
