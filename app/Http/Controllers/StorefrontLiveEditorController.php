<?php

namespace App\Http\Controllers;

use App\Filament\Pages\StorefrontAppearance;
use App\Models\Category;
use App\Models\StorefrontHomeLayout;
use App\Storefront\HomeLayout;
use App\Storefront\Storefront;
use App\Storefront\StorefrontMenus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StorefrontLiveEditorController extends Controller
{
    public function show(Request $request, Storefront $storefront)
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.admin.auth.login'));
        }

        $this->authorizeAdmin($request);

        return response()->view('filament.pages.storefront-live-editor', [
            'theme' => $storefront->theme,
            'themeLabel' => Storefront::THEMES[$storefront->theme],
            'home' => new HomeLayout($storefront->theme),
            'backUrl' => StorefrontAppearance::getUrl(['theme' => $storefront->theme], panel: 'admin'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, Storefront $storefront, CatalogController $catalog)
    {
        $this->authorizeAdmin($request);

        return response($catalog->home($request, $storefront))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function categories(Request $request, Storefront $storefront)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $term = trim($data['q'] ?? '');
        $pattern = '%'.addcslashes($term, '\\%_').'%';
        $page = Category::query()->with('parent')
            ->withCount(['products as published_count' => fn ($query) => $query->published()])
            ->with(['products' => fn ($query) => $query->published()->orderByDesc('is_featured')->orderBy('id')->limit(1)])
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', $pattern)->orWhereLike('slug', $pattern)))
            ->orderBy('name')->orderBy('id')->paginate(8);

        return response()->json([
            'items' => $page->getCollection()->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'parent' => $category->parent?->name,
                'path' => '/danh-muc/'.rawurlencode($category->slug),
                'count' => $category->published_count,
                'image' => $category->products->first()?->imageUrl() ?? $storefront->productFallbackUrl(),
            ]),
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function categoryPreview(Request $request, Category $category, CatalogController $catalog)
    {
        $this->authorizeAdmin($request);

        return response()->view('store.themes.forklift.home-items.catalog', $catalog->categoryPreviewData($category))
            ->header('Cache-Control', 'private, no-store');
    }

    public function linkTargets(Request $request, string $type)
    {
        $this->authorizeAdmin($request);
        abort_unless(in_array($type, ['product', 'article'], true), 404);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $name = StorefrontMenus::TARGETS[$type]['name'];
        $prefix = StorefrontMenus::TARGETS[$type]['path'];
        $term = trim($data['q'] ?? '');
        $pattern = '%'.addcslashes($term, '\\%_').'%';
        $query = StorefrontMenus::targetQuery($type);
        if ($type === 'product') {
            $query->with('category');
        }
        $page = $query
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike($name, $pattern)->orWhereLike('slug', $pattern)
                ->when($type === 'product', fn ($query) => $query->orWhereLike('sku', $pattern))))
            ->orderBy($name)->orderBy('id')->paginate(8);

        return response()->json([
            'items' => $page->getCollection()->map(fn (Model $record): array => [
                'id' => $record->getKey(),
                'name' => $record->{$name},
                'path' => $prefix.rawurlencode($record->slug),
                'detail' => $type === 'product' ? $record->category?->name : null,
                'image' => $type === 'product' ? $record->imageUrl() : null,
            ]),
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function themePreview(Request $request, string $theme, Storefront $storefront, CatalogController $catalog)
    {
        if ($request->isMethod('GET') && ! $request->expectsJson() && ! $request->user()) {
            return redirect()->guest(route('filament.admin.auth.login'));
        }

        $this->authorizeAdmin($request);
        abort_unless(isset(Storefront::THEMES[$theme]), 404);

        $options = $storefront->options;
        if ($request->isMethod('post')) {
            $draft = $request->input('draft');
            abort_unless(is_string($draft) && strlen($draft) <= 32768, 422);
            $draft = json_decode($draft, true);
            abort_unless(is_array($draft), 422);

            $slides = $draft['hero_slides'] ?? [];
            $slides = is_array($slides) ? array_slice(array_values($slides), 0, 6) : [];

            $options['themes'][$theme] = array_replace($options['themes'][$theme] ?? [], [
                'name' => $this->previewText($draft['name'] ?? null, 100),
                'logo_url' => $this->previewImage($draft['logo_url'] ?? null),
                'hero_title' => $this->previewText($draft['hero_title'] ?? null, 100),
                'hero_accent' => $this->previewText($draft['hero_accent'] ?? null, 100),
                'hero_description' => $this->previewText($draft['hero_description'] ?? null, 250),
                'hero_url' => $this->previewImage($draft['hero_url'] ?? null),
                'hero_mobile_url' => $this->previewImage($draft['hero_mobile_url'] ?? null),
                'hero_mode' => ($draft['hero_mode'] ?? null) === 'slides' ? 'slides' : 'single',
                'hero_full_width' => is_bool($draft['hero_full_width'] ?? null) ? $draft['hero_full_width'] : $theme === 'classic',
                'hero_slides' => array_map(fn ($slide): array => [
                    'desktop' => is_array($slide) ? $this->previewImage($slide['desktop'] ?? null) : null,
                    'mobile' => is_array($slide) ? $this->previewImage($slide['mobile'] ?? null) : null,
                ], $slides),
            ]);

            $placeholder = $draft['product_placeholder'] ?? [];
            $mode = $placeholder['mode'] ?? null;
            $options['product_placeholders'][$theme] = [
                'mode' => in_array($mode, ['theme', 'generic', 'custom'], true) ? $mode : 'theme',
                'url' => $this->previewImage($placeholder['url'] ?? null),
            ];
        }

        $preview = new Storefront($theme, $options);
        // The storefront's image components also resolve the current theme.
        app()->instance(Storefront::class, $preview);
        try {
            return response($catalog->home($request, $preview)->render())
                ->header('Cache-Control', 'private, no-store')
                ->header('X-Robots-Tag', 'noindex, nofollow');
        } finally {
            app()->instance(Storefront::class, $storefront);
        }
    }

    private function previewText(mixed $value, int $maxLength): ?string
    {
        return is_string($value) ? mb_substr($value, 0, $maxLength) : null;
    }

    private function previewImage(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 2048
            && str_starts_with(strtolower($value), 'https://') && filter_var($value, FILTER_VALIDATE_URL)
            ? $value
            : null;
    }

    public function publish(Request $request, Storefront $storefront)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'theme' => ['required', 'string', Rule::in(array_keys(Storefront::THEMES))],
            'revision' => ['present', 'nullable', 'uuid'],
        ]);

        abort_if($data['theme'] !== $storefront->theme, 409, 'Theme đang dùng đã thay đổi. Tải lại trình chỉnh sửa.');

        $home = new HomeLayout($storefront->theme);
        $layout = $request->validate($home->rules($request->input('layout.order')))['layout'];
        $layout['sections'] = array_intersect_key($layout['sections'], array_flip([...$layout['order'], 'phones']));
        if ($storefront->theme === 'forklift') {
            if (isset($home->layout['sections']['phones'])) {
                $layout['sections']['phones'] ??= $home->layout['sections']['phones'];
            }
            $layout['contact_phones'] = $home->outerPhones();
            if (isset($home->layout['footer_details'])) {
                $layout['footer_details'] = $home->layout['footer_details'];
            }
        }
        $revision = StorefrontHomeLayout::publishRevision($storefront->theme, $data['revision'], $layout);

        abort_if($revision === null, 409, 'Trang chủ đã được cập nhật ở nơi khác. Tải lại trình chỉnh sửa để xem bản mới.');

        return response()->json(['revision' => $revision]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasPermission('storefront.manage') === true, 403);
    }
}
