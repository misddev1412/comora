<?php

namespace App\Filament\Support;

use App\Filament\ActionIcons;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

/**
 * Panel-wide table conventions (admin UI guideline §3.2). FROZEN API:
 *
 *   TableDefaults::register(): void
 *       Called once from AdminPanelProvider::boot(). Applies to every table:
 *       pagination 10 / 25 / 50 (default 25, enforced), ungrouped record actions rendered as
 *       icon buttons with the label as tooltip, edit/view/download default to gray.
 *
 *   TableDefaults::rowActions(array $inline, array $grouped = []): array
 *       At most 2 inline actions (primary + one frequent); the rest go into a "…" group.
 *       Destructive actions (delete, forceDelete, or any action whose name starts with
 *       "delete") are moved to the end of the group behind a divider.
 *       ->recordActions(TableDefaults::rowActions([EditAction::make()], [ReplicateAction::make(), DeleteAction::make()]))
 *
 *   TableDefaults::emptyState(Table $table, string $heading, ?string $description = null,
 *       string|BackedEnum|null $icon = null, ?Action $action = null): Table
 *       ->emptyState heading "Chưa có {đối tượng}", one explanatory sentence, a domain icon, optional CTA.
 *       TableDefaults::emptyState($table, 'Chưa có đơn hàng', 'Đơn hàng xuất hiện khi khách đặt mua.', Heroicon::OutlinedShoppingBag, CreateAction::make())
 *
 *   TableDefaults::money(string $name, ?string $label = null): TextColumn
 *       VND, "12.000.000 ₫" (no ".00"), right-aligned, does not grow or wrap.
 *
 *   TableDefaults::dateTime(string $name, ?string $label = null): TextColumn
 *       "d/m/Y H:i" in Asia/Ho_Chi_Minh, does not grow or wrap, relative time as tooltip.
 *
 *   TableDefaults::formatVnd(mixed $amount): string      "12.000.000 ₫"; keeps 2 decimals only when non-zero
 *   TableDefaults::TIMEZONE, TableDefaults::DATE_TIME_FORMAT, TableDefaults::PAGINATION_OPTIONS
 */
final class TableDefaults
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public const DATE_TIME_FORMAT = 'd/m/Y H:i';

    public const PAGINATION_OPTIONS = [10, 25, 50];

    public const DEFAULT_PAGINATION = 25;

    public const MAX_INLINE_ACTIONS = 2;

    public static function register(): void
    {
        Table::configureUsing(function (Table $table): void {
            $table
                ->paginated(self::PAGINATION_OPTIONS)
                ->defaultPaginationPageOption(self::DEFAULT_PAGINATION)
                ->enforcePaginationPageOptions();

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

    /**
     * @param  array<Action|ActionGroup>  $inline  shown in the row (at most self::MAX_INLINE_ACTIONS)
     * @param  array<Action|ActionGroup>  $grouped  moved into the "…" menu
     * @return array<Action|ActionGroup>
     */
    public static function rowActions(array $inline, array $grouped = []): array
    {
        $inline = array_values($inline);

        if (count($inline) > self::MAX_INLINE_ACTIONS) {
            $grouped = [...array_slice($inline, self::MAX_INLINE_ACTIONS), ...$grouped];
            $inline = array_slice($inline, 0, self::MAX_INLINE_ACTIONS);
        }

        if ($grouped === []) {
            return $inline;
        }

        $destructive = array_values(array_filter($grouped, self::isDestructive(...)));
        $regular = array_values(array_filter($grouped, fn ($action): bool => ! self::isDestructive($action)));

        $items = match (true) {
            $destructive === [] => $regular,
            $regular === [] => $destructive,
            default => [
                ActionGroup::make($regular)->dropdown(false),
                ActionGroup::make($destructive)->dropdown(false),
            ],
        };

        return [
            ...$inline,
            ActionGroup::make($items)
                ->label('Thao tác khác')
                ->icon(ActionIcons::MORE)
                ->tooltip('Thao tác khác')
                ->color('gray'),
        ];
    }

    public static function emptyState(
        Table $table,
        string $heading,
        ?string $description = null,
        string|BackedEnum|null $icon = null,
        ?Action $action = null,
    ): Table {
        return $table
            ->emptyStateHeading($heading)
            ->emptyStateDescription($description)
            ->emptyStateIcon($icon ?? Heroicon::OutlinedInbox)
            ->emptyStateActions($action ? [$action] : []);
    }

    public static function money(string $name, ?string $label = null): TextColumn
    {
        return TextColumn::make($name)
            ->label($label ?? 'Số tiền')
            ->formatStateUsing(fn (mixed $state): string => self::formatVnd($state))
            ->alignEnd()
            ->grow(false)
            ->extraAttributes(['class' => 'admin-nowrap-cell']);
    }

    public static function dateTime(string $name, ?string $label = null): TextColumn
    {
        return TextColumn::make($name)
            ->label($label ?? 'Thời gian')
            ->dateTime(self::DATE_TIME_FORMAT, self::TIMEZONE)
            ->tooltip(fn (mixed $state): ?string => $state ? Carbon::parse($state)->locale('vi')->diffForHumans() : null)
            ->grow(false)
            ->extraAttributes(['class' => 'admin-nowrap-cell']);
    }

    public static function formatVnd(mixed $amount): string
    {
        $numeric = (float) ($amount ?? 0);
        $decimals = fmod($numeric, 1.0) === 0.0 ? 0 : 2;

        return number_format($numeric, $decimals, ',', '.').' ₫';
    }

    private static function isDestructive(Action|ActionGroup $action): bool
    {
        if ($action instanceof ActionGroup) {
            return false;
        }

        $name = (string) $action->getName();

        return $name === 'forceDelete' || str_starts_with($name, 'delete');
    }
}
