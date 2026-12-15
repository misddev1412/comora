<?php

namespace App\Filament\Forms;

use App\Filament\ActionIcons;
use App\Storefront\MenuIcons;
use Filament\Actions\Action;
use Filament\Forms\Components\ViewField;

final class MenuIconPicker
{
    public static function make(): ViewField
    {
        return ViewField::make('icon')
            ->label('Biểu tượng')
            ->view('filament.forms.menu-icon-picker')
            ->in(array_keys(MenuIcons::OPTIONS))
            ->dehydrated(fn (mixed $state): bool => filled($state))
            ->registerActions([
                Action::make('chooseMenuIcon')
                    ->label('Chọn biểu tượng')
                    ->icon(ActionIcons::EDIT)
                    ->button()->color('gray')->outlined()
                    ->modalHeading('Chọn biểu tượng')
                    ->modalWidth('xl')
                    ->modalSubmitActionLabel('Dùng biểu tượng này')
                    ->modalCancelActionLabel('Hủy')
                    ->schema([
                        ViewField::make('choice')
                            ->label('Biểu tượng')->hiddenLabel()
                            ->view('filament.forms.menu-icon-grid')
                            ->required()->in(array_keys(MenuIcons::OPTIONS)),
                    ])
                    ->fillForm(function (ViewField $schemaComponent): array {
                        $icon = $schemaComponent->getState();

                        return ['choice' => is_string($icon) && isset(MenuIcons::OPTIONS[$icon]) ? $icon : 'none'];
                    })
                    ->action(function (Action $action, array $data): void {
                        $field = $action->getSchemaComponent();
                        $field->makeSetUtility()($field, $data['choice']);
                    }),
            ]);
    }
}
