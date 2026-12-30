<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Category;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Storefront\ForkliftCatalog;
use App\Storefront\HomeLayout;
use App\Storefront\ProductPage;
use App\Storefront\Storefront;
use App\Storefront\VisitStatistics;
use App\Support\EditorialHtml;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CatalogController extends Controller
{
    public function home(Request $request, Storefront $storefront)
    {
        $homeLayout = new HomeLayout($storefront->theme);
        $preview = $request->routeIs('admin.storefront-live.preview');
        $themePreview = $request->routeIs('admin.storefront-theme.preview');
        $withCatalog = $preview || $homeLayout->firstVisible('catalog') !== null;
        $hero = $preview ? 'hero' : $homeLayout->firstVisible('hero');
        $homeData = [
            'homeLayout' => $homeLayout,
            'homePreview' => $preview,
            'themePreview' => $themePreview,
            'canonical' => $preview || $themePreview ? null : $this->canonical('home'),
            'categories' => $withCatalog ? $this->sidebarCategories() : collect(),
        ];

        if ($storefront->theme === 'forklift') {
            $selectedCategories = collect($homeLayout->renderedSections($preview))
                ->filter(fn (string $section): bool => $homeLayout->sectionType($section) === 'catalog')
                ->flatMap(fn (string $section): array => $homeLayout->items($section))
                ->pluck('source')
                ->filter(fn (string $source): bool => str_starts_with($source, 'category-'))
                ->map(fn (string $source): string => substr($source, 9))->unique()->values()->all();
            $contactReference = $request->session()->get('contact.reference') ?? (string) Str::ulid();
            if (! $themePreview) {
                $request->session()->put('contact.reference', $contactReference);
            }

            $description = $storefront->option('hero_description', 'Tra cứu phụ tùng theo mã hoặc liên hệ kỹ thuật viên để đối chiếu model xe.');

            return $storefront->view('home', $homeData + [
                'title' => $storefront->option('name', 'MGA Forklift').' | Phụ tùng xe nâng',
                'description' => $storefront->option('share_description', Storefront::DEFAULT_SHARE_DESCRIPTION),
                'defaultHeroDescription' => $description,
                'demoProducts' => $withCatalog ? app(ForkliftCatalog::class)->products() : collect(),
                'catalogRows' => $withCatalog ? app(ForkliftCatalog::class)->homeRows() : [],
                'homeCategoryGroups' => $withCatalog ? $this->homeCategoryGroups($selectedCategories) : collect(),
                'contactReference' => $contactReference,
                'topics' => QuoteRequest::TOPICS,
                'homeArticles' => $preview || $homeLayout->firstVisible('news') !== null ? $this->homeArticles() : collect(),
                'visitStatistics' => $preview || $themePreview || $homeLayout->firstVisible('traffic') !== null
                    ? app(VisitStatistics::class)->counts() : [],
            ]);
        }

        $description = $storefront->option('hero_description', 'Tra cứu phụ tùng xe nâng theo mã, thương hiệu và model. Xem động cơ, thủy lực, phụ tùng điện và gửi yêu cầu báo giá cho MGA Forklift.');

        return $storefront->view('home', $homeData + [
            'title' => 'Phụ tùng xe nâng chính hãng | '.$storefront->option('name', 'MGA Forklift'),
            'description' => $storefront->option('share_description', $hero ? $homeLayout->text($hero, 'description', $description) : $description),
            'homeCategoryGroups' => $withCatalog ? $this->homeCategoryGroups() : collect(),
            'products' => $withCatalog ? Product::published()->withVariantAvailability()->with('category')->orderByDesc('is_featured')->orderBy('id')->limit(8)->get() : collect(),
        ]);
    }

    public function listing(Request $request, Storefront $storefront, ?Category $category = null)
    {
        $search = $request->query('q');
        $term = is_string($search) ? Str::limit(trim($search), 100, '') : '';
        $query = Product::published()->withVariantAvailability()->with('category.parent')->orderBy('id');

        if ($category?->exists) {
            $query->whereIn('category_id', $category->children()->pluck('id')->push($category->id));
        }

        if ($term !== '') {
            $pattern = '%'.addcslashes($term, '\\%_').'%';
            $query->where(function (Builder $query) use ($pattern) {
                $query->whereLike('name', $pattern)
                    ->orWhereLike('sku', $pattern)
                    ->orWhereHas('category', fn (Builder $category) => $category->whereLike('name', $pattern)
                        ->orWhereHas('parent', fn (Builder $parent) => $parent->whereLike('name', $pattern)))
                    ->orWhereHas('brand', fn (Builder $brand) => $brand->whereLike('name', $pattern))
                    ->orWhereHas('forkliftModels', fn (Builder $model) => $model->whereLike('code', $pattern));
            });
        }

        $products = $query->paginate(24)->appends($term === '' ? [] : ['q' => $term]);
        abort_if($products->currentPage() > $products->lastPage(), 404);

        $category = $category?->exists ? $category : null;
        $heading = $category?->name ?? 'Phụ tùng xe nâng';
        $parameters = $category ? ['category' => $category->slug] : [];
        if ($term === '' && $products->currentPage() > 1) {
            $parameters['page'] = $products->currentPage();
        }

        $editorial = app(EditorialHtml::class);
        $categoryDescription = $editorial->fromPlainTextOrHtml($category?->description);

        return $storefront->view($category ? 'category' : 'listing', [
            'title' => ($term === '' ? $heading : "Tìm phụ tùng: {$term}").' | '.$storefront->option('name', 'MGA Forklift'),
            'heading' => $heading,
            'categoryDescription' => $categoryDescription,
            'description' => $editorial->text($categoryDescription) ?? "Tra cứu {$heading} theo mã phụ tùng, thương hiệu hoặc model xe nâng. Gửi danh sách để MGA kiểm tra và báo giá.",
            'canonical' => $this->canonical($category ? 'categories.show' : 'products.index', $parameters),
            'noindex' => $term !== '' || $products->isEmpty(),
            'category' => $category,
            'childCategories' => $category?->children()->where('show_in_sidebar', true)->inTreeOrder()->get(),
            'categories' => $category ? collect() : $this->sidebarCategories(),
            'products' => $products,
            'term' => $term,
        ]);
    }

    public function show(Request $request, string $slug)
    {
        $product = Product::published()->with(['category', 'brand', 'forkliftModels.brand'])->where('slug', $slug)->firstOrFail();
        $variants = $product->variants_enabled ? $product->variants()->orderBy('sort_order')->orderBy('id')->get() : collect();
        $requestedVariant = $request->old('variant_id', $request->query('variant'));
        $url = $this->canonical('products.show', ['slug' => $product->slug]);

        return app(ProductPage::class)->view($product, $variants, $requestedVariant, $url);
    }

    public function articles(Storefront $storefront)
    {
        $articles = Article::published()->latest('published_at')->orderByDesc('id')->get();
        $featured = $articles->first(fn (Article $article): bool => filled($article->image_path));
        if ($featured) {
            $articles = $articles->reject(fn (Article $article): bool => $article->is($featured))->prepend($featured);
        }

        return $storefront->view('articles', [
            'title' => 'Tin tức & kinh nghiệm | '.$storefront->option('name', 'MGA Forklift'),
            'description' => 'Tin tức, hướng dẫn bảo dưỡng và tra cứu kỹ thuật xe nâng.',
            'canonical' => $this->canonical('articles.index'),
            'articles' => $articles,
            'noindex' => $articles->isEmpty(),
        ]);
    }

    public function article(string $slug, Storefront $storefront, EditorialHtml $html)
    {
        $article = Article::published()->where('slug', $slug)->firstOrFail();
        $title = $article->seo_title ?: $article->title;

        return $storefront->view('article', [
            'title' => $title.' | '.$storefront->option('name', 'MGA Forklift'),
            'description' => Str::limit($article->seo_description ?: ($article->summary ?: ($html->text($article->body) ?? $title)), 155),
            'canonical' => $this->canonical('articles.show', ['slug' => $slug]),
            'article' => $article,
            'body' => $html->clean($article->body),
            'image' => $article->image_path === null ? null : asset($article->image_path),
        ]);
    }

    public function sitemap()
    {
        return response()->stream(function () {
            echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            $emit = function (string $name, array $parameters = []) {
                echo '<url><loc>'.htmlspecialchars($this->canonical($name, $parameters), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>'."\n";
            };

            $emit('home');
            if (Product::published()->exists()) {
                $emit('products.index');
            }
            foreach ($this->visibleCategories()->select(['id', 'slug'])->lazyById() as $category) {
                $emit('categories.show', ['category' => $category->slug]);
            }
            foreach (Product::published()->select(['id', 'slug'])->lazyById() as $product) {
                $emit('products.show', ['slug' => $product->slug]);
            }

            if (Article::published()->exists()) {
                $emit('articles.index');
            }
            foreach (Article::published()->select(['id', 'slug'])->lazyById() as $article) {
                $emit('articles.show', ['slug' => $article->slug]);
            }

            echo '</urlset>';
        }, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots()
    {
        return response("User-agent: *\nAllow: /\nSitemap: ".$this->canonical('sitemap')."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function canonical(string $name, array $parameters = []): string
    {
        return rtrim(config('app.url'), '/').route($name, $parameters, false);
    }

    private function homeArticles(): Collection
    {
        $preferred = [
            'huong-dan-thay-the-phu-tung-xe-nang-10-tan',
            'dau-hieu-xe-nang-can-thay-phu-tung-ngay-de-tranh-hong-hoc-nghiem-trong',
            'huong-dan-bao-duong-xe-nang-dung-cach-giup-keo-dai-tuoi-tho-and-giam-chi-phi-sua-chua',
        ];
        $bySlug = Article::published()->whereIn('slug', $preferred)->get()->keyBy('slug');
        $latest = Article::published()->whereNotIn('slug', $preferred)->latest('published_at')->orderByDesc('id')->limit(3)->get();

        return collect($preferred)->map(fn (string $slug) => $bySlug->get($slug) ?? $latest->shift());
    }

    public function categoryPreviewData(Category $category): array
    {
        $source = 'category-'.$category->id;

        return [
            'item' => ['source' => $source, 'title' => ''],
            'catalogCategories' => collect([$source => $category]),
            'catalogProducts' => collect([$source => $this->homeCategoryGroups([$category->id])->first()['products'] ?? collect()]),
            'homePreview' => true,
        ];
    }

    private function homeCategoryGroups(?array $ids = null): Collection
    {
        $featuredProducts = fn ($query) => $query->published()->withVariantAvailability()->with('category.parent')
            ->orderByDesc('is_featured')->orderBy('id')->limit(4);

        return $this->visibleCategories()
            ->when($ids === null,
                fn (Builder $query) => $query->where('show_on_home', true),
                fn (Builder $query) => $query->whereIn('id', $ids))
            ->with(['parent', 'products' => $featuredProducts, 'children.products' => $featuredProducts])
            ->get()
            ->sortBy([
                fn (Category $a, Category $b) => ($a->parent ?? $a)->sort_order <=> ($b->parent ?? $b)->sort_order,
                fn (Category $a, Category $b) => ($a->parent_id ?? $a->id) <=> ($b->parent_id ?? $b->id),
                fn (Category $a, Category $b) => ($a->parent_id !== null) <=> ($b->parent_id !== null),
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ])
            ->map(fn (Category $category) => [
                'category' => $category,
                'products' => $category->products->concat($category->children->flatMap->products)
                    ->sortBy([['is_featured', 'desc'], ['id', 'asc']])->take(4)->values(),
            ]);
    }

    private function sidebarCategories(): Collection
    {
        return Category::query()
            ->whereNull('parent_id')
            ->where('show_in_sidebar', true)
            ->with(['children' => fn ($query) => $query->where('show_in_sidebar', true)->inTreeOrder()])
            ->inTreeOrder()->get();
    }

    private function visibleCategories(): Builder
    {
        return Category::where(function (Builder $query) {
            $query->whereHas('products', $this->publishedProducts())
                ->orWhereHas('children.products', $this->publishedProducts());
        });
    }

    private function publishedProducts(): Closure
    {
        return fn (Builder $products) => $products->published();
    }
}
