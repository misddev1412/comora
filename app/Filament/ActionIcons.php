<?php

namespace App\Filament;

use Filament\Actions\Action;
use Filament\Actions\View\ActionsIconAlias;
use Filament\Forms\View\FormsIconAlias;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\Heroicon;

final class ActionIcons
{
    public const ADD = Heroicon::OutlinedPlus;

    public const SAVE = Heroicon::OutlinedCheck;

    public const CANCEL = Heroicon::OutlinedXMark;

    public const EDIT = Heroicon::OutlinedPencilSquare;

    public const QUICK_EDIT = Heroicon::OutlinedBolt;

    public const VIEW = Heroicon::OutlinedEye;

    public const DELETE = Heroicon::OutlinedTrash;

    public const MOVE = Heroicon::OutlinedArrowsUpDown;

    public const DRAG = Heroicon::OutlinedBars3;

    public const UP = Heroicon::OutlinedArrowUp;

    public const DOWN = Heroicon::OutlinedArrowDown;

    public const EXPAND = Heroicon::OutlinedChevronRight;

    public const COLLAPSE = Heroicon::OutlinedChevronDown;

    public const PREVIOUS = Heroicon::OutlinedChevronLeft;

    public const NEXT = Heroicon::OutlinedChevronRight;

    public const FIRST = Heroicon::OutlinedChevronDoubleLeft;

    public const LAST = Heroicon::OutlinedChevronDoubleRight;

    public const OPEN = Heroicon::OutlinedArrowTopRightOnSquare;

    public const UPLOAD = Heroicon::OutlinedArrowUpTray;

    public const DOWNLOAD = Heroicon::OutlinedArrowDownTray;

    public const IMAGE = Heroicon::OutlinedPhoto;

    public const LINK = Heroicon::OutlinedLink;

    public const RESET = Heroicon::OutlinedArrowUturnLeft;

    public const IMPORT = Heroicon::OutlinedArrowUpTray;

    public const HISTORY = Heroicon::OutlinedClock;

    public const NAVIGATE = Heroicon::OutlinedArrowRight;

    public const MORE = Heroicon::OutlinedEllipsisVertical;

    public static function register(): void
    {
        FilamentIcon::register([
            ActionsIconAlias::CREATE_ACTION_GROUPED => self::ADD,
            ActionsIconAlias::EDIT_ACTION => self::EDIT,
            ActionsIconAlias::EDIT_ACTION_GROUPED => self::EDIT,
            ActionsIconAlias::VIEW_ACTION => self::VIEW,
            ActionsIconAlias::VIEW_ACTION_GROUPED => self::VIEW,
            ActionsIconAlias::DELETE_ACTION => self::DELETE,
            ActionsIconAlias::DELETE_ACTION_GROUPED => self::DELETE,
            FormsIconAlias::COMPONENTS_SELECT_ACTIONS_CREATE_OPTION => self::ADD,
            FormsIconAlias::COMPONENTS_SELECT_ACTIONS_EDIT_OPTION => self::QUICK_EDIT,
            FormsIconAlias::COMPONENTS_REPEATER_ACTIONS_DELETE => self::DELETE,
            FormsIconAlias::COMPONENTS_REPEATER_ACTIONS_REORDER => self::DRAG,
            FormsIconAlias::COMPONENTS_REPEATER_ACTIONS_MOVE_UP => self::UP,
            FormsIconAlias::COMPONENTS_REPEATER_ACTIONS_MOVE_DOWN => self::DOWN,
            FormsIconAlias::COMPONENTS_KEY_VALUE_ACTIONS_DELETE => self::DELETE,
            FormsIconAlias::COMPONENTS_KEY_VALUE_ACTIONS_REORDER => self::DRAG,
        ]);

        Action::configureUsing(function (Action $action): void {
            $action->modalCancelActionLabel('Hủy');

            $icon = match ($action->getName()) {
                'create', 'createAnother' => self::ADD,
                'edit' => self::EDIT,
                'view' => self::VIEW,
                'delete' => self::DELETE,
                'save', 'submit' => self::SAVE,
                'cancel' => self::CANCEL,
                default => null,
            };

            if ($icon !== null) {
                $action->icon($icon);
            }
        });
    }
}
