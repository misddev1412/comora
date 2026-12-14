<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Resources\CategoryResource;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\WithPagination;

class ManageCategories extends Page
{
    use WithPagination;

    protected static string $resource = CategoryResource::class;

    protected static ?string $title = 'Danh mục';

    protected string $view = 'filament.pages.category-tree';

    public string $search = '';

    public int $perPage = 15;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm danh mục')];
    }

    protected function getViewData(): array
    {
        $search = trim($this->search);
        $term = '%'.addcslashes(mb_substr($search, 0, 120), '\\%_').'%';
        $roots = Category::query()->whereNull('parent_id')->withCount('products')
            ->with(['children' => fn ($query) => $query->inTreeOrder()->withCount('products')])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', $term)
                ->orWhereHas('children', fn (Builder $query) => $query->whereLike('name', $term))))
            ->inTreeOrder()->paginate($this->pageSize());

        return ['roots' => $roots, 'reorderEnabled' => $search === ''];
    }

    private function pageSize(): int
    {
        return in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
    }

    public function moveCategoryToAction(): Action
    {
        return Action::make('moveCategoryTo')
            ->label('Di chuyển')->icon(Heroicon::OutlinedArrowsUpDown)->iconButton()->color('gray')
            ->modalHeading('Di chuyển danh mục')->modalSubmitActionLabel('Di chuyển')
            ->authorize(fn (array $arguments): bool => ($category = Category::find($arguments['id'] ?? null))
                && CategoryResource::canEdit($category))
            ->schema([
                Select::make('position')->label('Vị trí')->options([
                    'before' => 'Đứng trước danh mục đích',
                    'after' => 'Đứng sau danh mục đích',
                    'inside' => 'Làm danh mục con',
                    'root' => 'Xuống cuối cấp gốc',
                ])->default('before')->required()->live()->in(['before', 'after', 'inside', 'root']),
                Select::make('target')->label('Danh mục đích')->searchable()->required()
                    ->visible(fn (Get $get): bool => $get('position') !== 'root')
                    ->getSearchResultsUsing(fn (string $search, Get $get): array => Category::query()
                        ->with('parent')->whereLike('name', '%'.addcslashes(trim($search), '\\%_').'%')
                        ->when($get('position') === 'inside', fn (Builder $query) => $query->whereNull('parent_id'))
                        ->inTreeOrder()->limit(50)->get()->mapWithKeys(fn (Category $category): array => [
                            $category->id => $category->parent ? $category->parent->name.' / '.$category->name : $category->name,
                        ])->all())
                    ->getOptionLabelUsing(fn ($value): ?string => Category::find($value)?->name),
            ])
            ->action(function (array $arguments, array $data): void {
                $this->moveCategory((int) $arguments['id'], isset($data['target']) ? (int) $data['target'] : null, $data['position']);
            });
    }

    #[Exposed]
    public function moveCategory(int $id, ?int $targetId, string $position): void
    {
        if (trim($this->search) !== '' || ! in_array($position, ['before', 'after', 'inside', 'root'], true)
            || ($position !== 'root' && $targetId === null)) {
            return;
        }

        DB::transaction(function () use ($id, $targetId, $position): void {
            DB::statement('LOCK TABLE categories IN SHARE ROW EXCLUSIVE MODE');
            $category = Category::findOrFail($id);
            abort_unless(CategoryResource::canEdit($category), 403);

            $target = $position === 'root' ? null : Category::findOrFail($targetId);
            if ($category->is($target)) {
                return;
            }

            $parentId = $position === 'inside' ? $target->id : $target?->parent_id;
            if ($parentId !== null && ($parentId === $category->id || $category->children()->exists()
                || ($position === 'inside' && $target->parent_id !== null))) {
                throw ValidationException::withMessages(['tree' => 'Cây hỗ trợ hai cấp. Danh mục có danh mục con phải nằm ở cấp gốc.']);
            }

            $siblings = Category::query()->where('parent_id', $parentId)->whereKeyNot($id)->inTreeOrder()->get();
            $targetIndex = $siblings->search(fn (Category $sibling): bool => $sibling->is($target));
            $index = match ($position) {
                'before' => $targetIndex,
                'after' => $targetIndex + 1,
                default => $siblings->count(),
            };

            $siblings->splice($index, 0, [$category]);
            foreach ($siblings->values() as $index => $sibling) {
                $sibling->forceFill(['parent_id' => $parentId, 'sort_order' => $index + 1])->save();
            }
        });

        $this->setPage(min($this->getPage(), max(1, (int) ceil(Category::whereNull('parent_id')->count() / $this->pageSize()))));
        $this->resetErrorBag('tree');
        Notification::make()->title('Đã cập nhật thứ tự danh mục')->success()->send();
    }
}
