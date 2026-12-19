<?php

namespace App\Filament\Forms;

use App\Filament\ActionIcons;
use App\Filament\Resources\ForkliftModelResource;
use App\Models\ForkliftModel;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;

use function Livewire\store;

class ProductCompatibilityField
{
    public static function make(): Select
    {
        return Select::make('forkliftModels')->label('Model xe tương thích')->multiple()
            ->relationship('forkliftModels', 'code', fn (Builder $query) => $query->with('brand'))
            ->getOptionLabelFromRecordUsing(static::label(...))
            ->searchable()
            ->getSearchResultsUsing(static::search(...))
            ->helperText('Tìm theo thương hiệu hoặc mã model. Có thể chọn nhiều model cho cùng một sản phẩm.')
            ->createOptionForm(ForkliftModelResource::fields())
            ->createOptionModalHeading('Thêm model tương thích')
            ->createOptionAction(fn (Action $action) => $action
                ->label('Thêm model')
                ->authorize(fn (): bool => ForkliftModelResource::canCreate()))
            ->suffixAction(static::editAction());
    }

    private static function editAction(): Action
    {
        return Action::make('editForkliftModel')
            ->label('Sửa model')->icon(ActionIcons::QUICK_EDIT)->iconButton()->tooltip('Sửa model')
            ->authorize(fn (): bool => ForkliftModelResource::canAccess())
            ->modalHeading('Sửa model tương thích')
            ->modalDescription('Thông tin model được dùng chung cho các sản phẩm đang liên kết.')
            ->modalSubmitActionLabel('Lưu model')
            ->model(ForkliftModel::class)
            ->schema([
                Select::make('model_id')->label('Model cần sửa')->searchable()->live()->required()
                    ->getSearchResultsUsing(static::search(...))
                    ->getOptionLabelUsing(function ($value): ?string {
                        $record = ForkliftModel::query()->with('brand')->find($value);

                        return $record ? static::label($record) : null;
                    })
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $record = ForkliftModel::find($state);
                        $set('brand_id', $record?->brand_id);
                        $set('code', $record?->code);
                    }),
                Group::make(ForkliftModelResource::fields('model_id'))
                    ->visible(fn (Get $get): bool => filled($get('model_id'))),
            ])
            ->action(function (array $data, Action $action): void {
                $record = ForkliftModel::findOrFail($data['model_id']);
                abort_unless(ForkliftModelResource::canEdit($record), 403);

                $record->update([
                    'brand_id' => $data['brand_id'],
                    'code' => $data['code'],
                ]);

                store($action->getLivewire())->unset('rememberedSelectRelationshipOptions');
                $action->getSchemaComponent()->refreshSelectedOptionLabel();
            });
    }

    private static function search(string $search): array
    {
        $query = ForkliftModel::query()->with('brand');

        foreach (preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $term = '%'.addcslashes($word, '\\%_').'%';
            $query->where(fn (Builder $query) => $query
                ->whereLike('code', $term)
                ->orWhereHas('brand', fn (Builder $brand) => $brand->whereLike('name', $term)));
        }

        return $query->orderBy('code')->orderBy('id')->limit(50)->get()
            ->mapWithKeys(fn (ForkliftModel $record): array => [$record->getKey() => static::label($record)])
            ->all();
    }

    private static function label(ForkliftModel $record): string
    {
        return $record->brand->name.' '.$record->code;
    }
}
