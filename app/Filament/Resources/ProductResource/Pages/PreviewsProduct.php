<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

trait PreviewsProduct
{
    protected function getFormActions(): array
    {
        return [
            Action::make('previewProduct')
                ->label('Xem trước')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->authorize(fn (): bool => $this instanceof EditProduct
                    ? ProductResource::canEdit($this->getRecord())
                    : ProductResource::canCreate())
                ->modalHeading('Xem trước tại cửa hàng')
                ->modalDescription('Bản xem trước dùng nội dung hiện tại trong biểu mẫu.')
                ->modalWidth('7xl')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Quay lại chỉnh sửa')
                ->modalContent(fn (): View => view('filament.forms.product-preview', [
                    'draft' => array_replace($this->data ?? [], [
                        'description_html' => $this->form->getComponentByStatePath('data.description_html', withAbsoluteStatePath: true)?->getState(),
                        'specifications' => $this->form->getComponentByStatePath('data.specifications', withAbsoluteStatePath: true)?->getState(),
                    ]),
                    'record' => $this instanceof EditProduct ? $this->getRecord() : null,
                ])),
            ...parent::getFormActions(),
        ];
    }
}
