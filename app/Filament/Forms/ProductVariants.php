<?php

namespace App\Filament\Forms;

use App\Filament\ActionIcons;
use App\Inventory\AdjustStock;
use App\Models\Product;
use App\Storefront\VariantMatrix;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductVariants
{
    public static function fields(): array
    {
        $enabled = fn (Get $get): bool => (bool) $get('variants_enabled');
        $metadata = fn (array $data, Get $get): array => $data
            + (VariantMatrix::combinations($get('variant_axes') ?? [])[$data['name']] ?? []);

        return [
            Toggle::make('variants_enabled')->label('Bật biến thể')->default(false)->live()
                ->helperText('Khi bật, giá và tồn kho được quản lý trong ma trận.'),
            Repeater::make('variant_axes')->label('Thuộc tính biến thể')
                ->visible($enabled)->defaultItems(0)->maxItems(VariantMatrix::MAX_AXES)
                ->addActionLabel('Thêm thuộc tính')
                ->addAction(fn (Action $action): Action => $action->icon(ActionIcons::ADD))
                ->helperText('Ví dụ, thêm thuộc tính Kích thước với các giá trị 80 mm và 100 mm. Nhấn Enter sau mỗi giá trị.')
                ->extraAttributes(['class' => 'product-variant-axes'])
                ->table([TableColumn::make('Thuộc tính')->width('30%'), TableColumn::make('Giá trị')])
                ->schema([
                    TextInput::make('name')->label('Thuộc tính')->placeholder('VD: Kích thước')->required()->maxLength(50),
                    TagsInput::make('values')->label('Giá trị')->placeholder('VD: 80 mm')->required(),
                ]),
            Actions::make([
                Action::make('generateVariantMatrix')->label('Tạo / cập nhật ma trận')
                    ->icon(ActionIcons::ADD)->iconButton()->tooltip('Tạo / cập nhật ma trận')->action(static::generate(...)),
                Action::make('bulkVariantPrices')->label('Áp giá hàng loạt')->icon(ActionIcons::EDIT)->iconButton()->color('gray')
                    ->tooltip('Áp giá hàng loạt')
                    ->disabled(fn (Get $get): bool => blank($get('variants')))
                    ->modalHeading('Áp một mức giá cho tất cả biến thể')
                    ->modalSubmitActionLabel('Áp dụng')
                    ->schema([self::price()->required()])
                    ->action(function (array $data, Get $get, Set $set): void {
                        $rows = $get('variants') ?? [];
                        foreach ($rows as &$row) {
                            $row['price_vnd'] = $data['price_vnd'];
                        }
                        unset($row);
                        $set('variants', $rows);
                    }),
                Action::make('bulkVariantStock')->label('Cập nhật tồn kho hàng loạt')->icon('heroicon-o-adjustments-horizontal')->iconButton()->color('gray')
                    ->tooltip('Cập nhật tồn kho hàng loạt')
                    ->disabled(fn (Get $get): bool => blank($get('variants')))
                    ->modalHeading('Cập nhật tồn kho cho tất cả biến thể trong ma trận')
                    ->modalDescription('Số lượng được thay trên từng dòng và có hiệu lực khi lưu sản phẩm.')
                    ->modalSubmitActionLabel('Áp dụng')
                    ->schema([
                        Toggle::make('unconfirmed')->label('Chuyển sang chưa cập nhật')->live(),
                        self::stock()->required()->visible(fn (Get $get): bool => ! $get('unconfirmed')),
                    ])
                    ->action(function (array $data, Get $get, Set $set): void {
                        $quantity = ($data['unconfirmed'] ?? false) ? null : $data['stock_quantity'];
                        $rows = $get('variants') ?? [];
                        foreach ($rows as &$row) {
                            $row['stock_quantity'] = $quantity;
                        }
                        unset($row);
                        $set('variants', $rows);
                    }),
            ])->key('productVariantActions')->visible($enabled),
            Repeater::make('variants')->label('Ma trận biến thể')
                ->helperText('Để trống tồn kho nếu chưa có số liệu, nhập 0 khi hết hàng. Tạo lại ma trận sau khi sửa thuộc tính. Các tổ hợp đã bỏ sẽ được gỡ khi lưu.')
                ->relationship()->orderColumn('sort_order')->reorderableWithDragAndDrop(false)
                ->visible($enabled)
                ->defaultItems(0)->minItems(1)->maxItems(VariantMatrix::MAX_VARIANTS)->addable(false)
                ->deleteAction(fn (Action $action, Get $get): Action => $action->visible(blank($get('variant_axes'))))
                ->extraItemActions([self::quickEditAction()])
                ->extraAttributes(['class' => 'product-variant-matrix'])
                ->table([
                    TableColumn::make('Tổ hợp')->width('32%'),
                    TableColumn::make('SKU'),
                    TableColumn::make('Giá (VND)'),
                    TableColumn::make('Tồn kho'),
                ])
                ->schema([
                    TextInput::make('name')->label('Tổ hợp')->required()->maxLength(255)->distinct()
                        ->readOnly(fn (Get $get): bool => filled($get('../../variant_axes'))),
                    TextInput::make('sku')->label('SKU')->maxLength(255)->distinct(),
                    self::price(),
                    self::stock(),
                ])
                ->rule(fn (Get $get, ?Product $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                    $combinations = VariantMatrix::combinations($get('variant_axes') ?? []);
                    if ($combinations === [] && blank($record?->variant_axes)) {
                        return;
                    }

                    $rows = is_array($value) ? $value : [];
                    $names = array_column($rows, 'name');
                    if (count($combinations) !== count($rows) || $combinations === [] || array_diff(array_keys($combinations), $names) !== []) {
                        $fail('Hãy tạo lại ma trận theo các thuộc tính hiện tại.');

                        return;
                    }

                    $saved = $record?->variants()->whereNotNull('combination_key')->pluck('combination_key', 'id') ?? collect();
                    $savedIds = $saved->flip();
                    foreach ($rows as $index => $row) {
                        $id = str_starts_with((string) $index, 'record-') ? substr((string) $index, 7) : null;
                        $key = $combinations[$row['name']]['combination_key'];
                        if ((isset($saved[$id]) && $saved[$id] !== $key)
                            || (isset($savedIds[$key]) && (string) $savedIds[$key] !== $id)) {
                            $fail('Tổ hợp đã thay đổi. Hãy tải lại sản phẩm rồi cập nhật ma trận.');

                            return;
                        }
                    }
                })
                ->mutateRelationshipDataBeforeCreateUsing($metadata)
                ->mutateRelationshipDataBeforeSaveUsing($metadata),
        ];
    }

    private static function quickEditAction(): Action
    {
        return Action::make('quickEditVariant')
            ->label('Sửa nhanh biến thể')->icon(ActionIcons::QUICK_EDIT)->iconButton()->color('gray')
            ->tooltip('Sửa nhanh biến thể')
            ->modalHeading(fn (array $arguments, Repeater $component): string => 'Sửa nhanh biến thể · '.($component->getState()[$arguments['item'] ?? '']['name'] ?? ''))
            ->modalDescription('Thay đổi có hiệu lực khi lưu sản phẩm. Nếu đổi tồn kho của sản phẩm đã lưu, nhập lý do điều chỉnh.')
            ->modalSubmitActionLabel('Áp dụng')
            ->fillForm(fn (array $arguments, Repeater $component): array => Arr::only(
                $component->getState()[$arguments['item'] ?? ''] ?? [],
                ['sku', 'price_vnd', 'stock_quantity'],
            ))
            ->schema([TextInput::make('sku')->label('SKU')->maxLength(255), self::price(), self::stock()])
            ->action(function (array $data, array $arguments, Repeater $component): void {
                $rows = $component->getState();
                $key = $arguments['item'] ?? '';
                if (isset($rows[$key])) {
                    $rows[$key] = array_replace($rows[$key], $data);
                    $component->state($rows);
                }
            });
    }

    private static function price(): TextInput
    {
        return TextInput::make('price_vnd')->label('Giá (VND)')->integer()->minValue(0)->maxValue(999999999999)
            ->placeholder('Báo giá');
    }

    private static function stock(): TextInput
    {
        return TextInput::make('stock_quantity')->label('Tồn kho')->integer()->minValue(0)->maxValue(AdjustStock::MAX_QUANTITY)
            ->placeholder('Chưa cập nhật');
    }

    private static function generate(Get $get, Set $set): void
    {
        try {
            $combinations = VariantMatrix::combinations($get('variant_axes') ?? []);
        } catch (ValidationException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        if ($combinations === []) {
            Notification::make()->title('Thêm ít nhất một thuộc tính trước khi tạo ma trận.')->warning()->send();

            return;
        }

        $existing = [];
        foreach ($get('variants') ?? [] as $index => $row) {
            $existing[$row['combination_key'] ?? ($row['name'] ?? '')] = [$index, $row];
        }

        $rows = [];
        foreach ($combinations as $name => $metadata) {
            [$index, $row] = $existing[$metadata['combination_key']] ?? $existing[$name] ?? [(string) Str::uuid(), []];
            $rows[$index] = ['name' => (string) $name] + $metadata + $row;
        }
        $set('variants', $rows);
    }
}
