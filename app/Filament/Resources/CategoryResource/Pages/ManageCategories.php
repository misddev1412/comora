<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\ActionIcons;
use App\Filament\Pages\ManageStorefrontMenus;
use App\Filament\Resources\CategoryResource;
use App\Models\Category;
use App\Storefront\Storefront;
use App\Storefront\StorefrontMenus;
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
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class ManageCategories extends Page
{
    use WithPagination;

    protected static string $resource = CategoryResource::class;

    protected static ?string $title = 'Danh mục';

    protected string $view = 'filament.pages.category-tree';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $placement = 'all';

    #[Url(except: 15)]
    public int $perPage = 15;

    #[Locked]
    public array $expandedCategories = [];

    public function mount(): void
    {
        $this->perPage = $this->pageSize();
    }

    public function updatedSearch(): void
    {
        $this->expandedCategories = [];
        $this->resetPage();
    }

    public function updatedPlacement(): void
    {
        if (! in_array($this->placement, ['all', 'home', 'hidden_sidebar'], true)) {
            $this->placement = 'all';
        }

        $this->expandedCategories = [];
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->pageSize();
        $this->expandedCategories = [];
        $this->resetPage();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manageSidebar')->label('Menu danh mục phụ tùng')->icon(ActionIcons::OPEN)
                ->color('gray')->outlined()
                ->visible(fn (): bool => ManageStorefrontMenus::canAccess())
                ->url(fn (): string => ManageStorefrontMenus::getUrl(['theme' => app(Storefront::class)->theme]).'#category-sidebar'),
            CreateAction::make()->label('Thêm danh mục'),
        ];
    }

    protected function getViewData(): array
    {
        $search = trim($this->search);
        $term = '%'.addcslashes(mb_substr($search, 0, 120), '\\%_').'%';
        $roots = Category::query()->whereNull('parent_id')->withCount(['products', 'children'])
            ->when($this->placement === 'home', fn (Builder $query) => $query->where('show_on_home', true))
            ->when($this->placement === 'hidden_sidebar', fn (Builder $query) => $query->where('show_in_sidebar', false))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', $term)
                ->orWhereHas('children', fn (Builder $query) => $query->whereLike('name', $term))))
            ->inTreeOrder()->paginate($this->pageSize());

        $expandedRoots = $roots->getCollection()
            ->filter(fn (Category $category): bool => isset($this->expandedCategories[$category->id]) && $category->children_count > 0);

        if ($expandedRoots->isNotEmpty()) {
            $expandedRoots->load(['children' => fn ($query) => $query->inTreeOrder()->withCount('products')]);
        }

        $theme = app(Storefront::class)->theme;

        return [
            'roots' => $roots,
            'reorderEnabled' => $search === '' && $this->placement === 'all',
            'usesCustomSidebar' => array_key_exists('children', StorefrontMenus::directory($theme, StorefrontMenus::forTheme($theme))),
        ];
    }

    #[Exposed]
    public function expandAll(): void
    {
        abort_unless(CategoryResource::canAccess(), 403);

        $rootIds = Category::query()->whereNull('parent_id')->has('children')->pluck('id')->all();
        $this->expandedCategories = array_fill_keys($rootIds, true);
    }

    #[Exposed]
    public function collapseAll(): void
    {
        abort_unless(CategoryResource::canAccess(), 403);

        $this->expandedCategories = [];
    }

    #[Exposed]
    public function toggleCategory(int $id): void
    {
        abort_unless(CategoryResource::canAccess(), 403);

        if (isset($this->expandedCategories[$id])) {
            unset($this->expandedCategories[$id]);

            return;
        }

        if (Category::query()->whereKey($id)->whereNull('parent_id')->has('children')->exists()) {
            $this->expandedCategories[$id] = true;
        }
    }

    private function pageSize(): int
    {
        return in_array($this->perPage, [10, 15, 25, 50], true) ? $this->perPage : 15;
    }

    public function deleteCategoryAction(): Action
    {
        return Action::make('deleteCategory')
            ->label('Xóa')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Xóa danh mục')
            ->modalDescription('Bạn có chắc chắn muốn xóa danh mục này không?')
            ->modalSubmitActionLabel('Xóa danh mục')
            ->authorize(fn (array $arguments): bool => ($category = Category::find($arguments['id'] ?? null))
                && CategoryResource::canDelete($category))
            ->action(function (array $arguments): void {
                $category = Category::findOrFail((int) $arguments['id']);

                if ($reason = CategoryResource::deleteBlockedReason($category)) {
                    Notification::make()
                        ->title('Không thể xóa danh mục')
                        ->body($reason)
                        ->danger()
                        ->send();

                    return;
                }

                unset($this->expandedCategories[$category->id]);
                $category->delete();

                Notification::make()
                    ->title('Đã xóa danh mục')
                    ->success()
                    ->send();
            });
    }

    public function quickEditCategoryAction(): Action
    {
        return Action::make('quickEditCategory')
            ->label('Sửa nhanh')->icon(ActionIcons::QUICK_EDIT)
            ->modalHeading('Sửa nhanh danh mục')
            ->modalWidth('3xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->modalSubmitActionLabel('Lưu danh mục')
            ->record(fn (array $arguments): ?Category => isset($arguments['id']) ? Category::find((int) $arguments['id']) : null)
            ->authorize(fn (?Category $record): bool => $record !== null && CategoryResource::canEdit($record))
            ->fillForm(fn (Category $record): array => $record->only(['name', 'slug', 'image_url', 'icon', 'show_on_home', 'show_in_sidebar']))
            ->schema([...CategoryResource::identityFields(), CategoryResource::visualSection(), CategoryResource::placementSection()])
            ->action(function (array $data, Category $record): void {
                $record->update($data);
                Notification::make()->title('Đã lưu danh mục')->success()->send();
            });
    }

    public function moveCategoryToAction(): Action
    {
        return Action::make('moveCategoryTo')
            ->label('Di chuyển')->icon(ActionIcons::MOVE)->iconButton()->color('gray')
            ->modalHeading('Di chuyển danh mục')->modalSubmitActionLabel('Di chuyển')
            ->modalSubmitAction(fn (Action $action): Action => $action->icon(ActionIcons::MOVE))
            ->modalWidth('lg')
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
        if (trim($this->search) !== '' || $this->placement !== 'all' || ! in_array($position, ['before', 'after', 'inside', 'root'], true)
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
