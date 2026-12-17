<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Concerns\GeneratesSlug;
use App\Filament\Resources\CategoryResource;
use App\Models\Category;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    use GeneratesSlug;

    protected static string $resource = CategoryResource::class;

    protected static ?string $title = 'Thêm danh mục';

    protected function fillForm(): void
    {
        parent::fillForm();

        $parentId = request()->integer('parent_id');
        if ($parentId > 0 && Category::whereKey($parentId)->whereNull('parent_id')->exists()) {
            $this->form->fill(array_merge($this->data ?? [], ['parent_id' => $parentId]));
        }
    }

    protected function slugSource(): string
    {
        return 'name';
    }

    protected function slugFallback(): string
    {
        return 'danh-muc';
    }
}
