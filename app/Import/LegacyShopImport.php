<?php

namespace App\Import;

use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Support\EditorialHtml;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class LegacyShopImport
{
    public const TABLES = [
        'brands', 'categories', 'product_categories', 'product_media', 'products',
        'inquiries', 'orders', 'order_items', 'posts', 'post_translations',
    ];

    public function __construct(private EditorialHtml $html) {}

    public function run(array $source, bool $dryRun): array
    {
        DB::beginTransaction();

        try {
            DB::selectOne('select pg_advisory_xact_lock(?)', [836509118]);
            $brands = $this->importPartners($source['brands']);
            $products = $this->importProducts($source, $brands);
            $inquiries = $this->importInquiries($source['inquiries'], $products);
            $orders = $this->importOrders($source['orders'], $source['order_items'], $products);
            $articles = $this->importArticles($source['posts'], $source['post_translations']);
            $report = [
                'Đối tác mới' => $brands->filter(fn (Brand $brand) => $brand->wasRecentlyCreated)->count(),
                'Sản phẩm thêm mới' => collect($products)->where('created', true)->count(),
                'Sản phẩm mẫu được bổ sung' => collect($products)->where('adopted', true)->count(),
                'Sản phẩm đã nhập trước đó' => collect($products)->where('existing', true)->count(),
                'Đường dẫn ảnh sản phẩm nguồn đã đọc' => count($source['product_media']),
                'Yêu cầu tư vấn mới' => $inquiries,
                'Đơn hàng mới' => $orders,
                'Bài viết mới' => $articles,
            ];

            $dryRun ? DB::rollBack() : DB::commit();

            return $report;
        } catch (\Throwable $error) {
            DB::rollBack();

            throw $error;
        }
    }

    private function importPartners(array $rows): Collection
    {
        return collect($rows)->map(function (array $row) {
            $logo = config('legacy-catalog.partner_logos.'.Str::slug($row['name']));

            return Brand::firstOrCreate(['name' => $row['name']], [
                'description' => $this->html->text($row['description']),
                'logo_url' => $logo ? "/themes/forklift/a{$logo}.webp" : $this->httpsUrl($row['logo']),
                'website' => $this->httpsUrl($row['website']),
                'is_partner' => true,
            ]);
        })->keyBy(fn (Brand $brand, int $index) => $rows[$index]['id']);
    }

    private function importProducts(array $source, Collection $brands): array
    {
        $categories = [];
        foreach (config('legacy-catalog.categories') as $slug => [$name, $parent]) {
            $categories[$slug] = Category::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'parent_id' => $parent === null ? null : $categories[$parent],
            ])->id;
        }

        $reference = config('forklift.reference_products');
        $rootSlugs = config('forklift.category_slugs');
        $legacyNames = collect($source['categories'])->pluck('name', 'id');
        $memberships = collect($source['product_categories'])->groupBy('product_id');
        $media = collect($source['product_media'])->where('type', 'image')->groupBy('product_id');
        $products = [];

        foreach ($source['products'] as $row) {
            $id = $row['id'];
            $slug = $this->slug($row['slug'], 'sản phẩm');
            $existing = Product::where('legacy_id', $id)->first();
            if ($existing) {
                $products[$id] = ['product' => $existing, 'existing' => true];

                continue;
            }

            $demo = $reference[$slug] ?? null;
            $product = Product::where('slug', $slug)->first();
            if ($product && ($demo === null || $product->legacy_id !== null)) {
                throw new RuntimeException("Slug sản phẩm đã được sử dụng: {$slug}.");
            }

            $linkedCategories = $memberships->get($id, collect())->pluck('category_id')->prepend($row['category_id'])
                ->filter()->map(fn (string $category) => config('legacy-catalog.legacy_categories.'.Str::slug($legacyNames[$category] ?? '')))
                ->filter()->unique()->values();
            $category = config("legacy-catalog.product_categories.{$slug}")
                ?? ($demo === null ? $linkedCategories->first() : $rootSlugs[$demo[1] - 1])
                ?? 'phu-tung-khac';
            $manufacturer = config("legacy-catalog.manufacturers.{$slug}");
            $brand = $row['brand_id'] ? $brands->get($row['brand_id']) : null;
            if ($manufacturer) {
                $brand = Brand::firstOrCreate(['name' => $manufacturer]);
            }

            $gallery = $media->get($id, collect())->sortBy([
                fn (array $a, array $b) => ($b['is_primary'] === 't') <=> ($a['is_primary'] === 't'),
                fn (array $a, array $b) => (int) $a['sort_order'] <=> (int) $b['sort_order'],
            ])->map(fn (array $image) => $this->httpsUrl($image['url']))->filter()->unique()->values()->all();
            $previewPath = $demo === null ? null : "/catalog/{$demo[0]}.webp";
            $previewPath = $previewPath && is_file(public_path($previewPath)) ? $previewPath : null;
            $price = $this->vnd($row['price']);
            $summary = $this->html->text($row['short_description']);
            $body = $this->html->clean($row['description'] ?? '');
            $attributes = [
                'legacy_id' => $id,
                'category_id' => $categories[$category],
                'brand_id' => $brand?->id ?? $product?->brand_id,
                'name' => $row['name'],
                'slug' => $slug,
                'sku' => $row['sku'] ?? $product?->sku ?? config("legacy-catalog.product_codes.{$slug}"),
                'summary' => $summary === null ? null : Str::limit($summary, 500, ''),
                'description' => $this->html->text($body),
                'description_html' => $body ?: null,
                'price_vnd' => $row['is_contact_price'] === 't' || $price === 0 ? null : $price,
                'compare_at_price_vnd' => $row['compare_at_price'] === null ? null : $this->vnd($row['compare_at_price']),
                'stock_quantity' => max(0, (int) $row['stock_quantity']),
                'image_path' => $product?->image_path ?? $previewPath,
                'gallery' => $gallery,
                'is_published' => $row['status'] === 'ACTIVE' && $row['is_active'] === 't',
                'is_featured' => $row['is_featured'] === 't',
                'seo_title' => $row['meta_title'],
                'seo_description' => $this->html->text($row['meta_description']),
                'updated_at' => $row['updated_at'],
            ];

            $products[$id] = [
                'created' => $product === null,
                'adopted' => $product !== null,
                'product' => tap($product ?? new Product, function (Product $record) use ($attributes, $row) {
                    $record->fill($attributes);
                    if (! $record->exists) {
                        $record->created_at = $row['created_at'];
                    }
                    $record->save();
                }),
            ];
        }

        return $products;
    }

    private function importInquiries(array $rows, array $products): int
    {
        $count = 0;
        foreach ($rows as $row) {
            if ($row['deleted_at'] !== null || $row['status'] === 'SPAM') {
                continue;
            }

            $request = QuoteRequest::firstOrCreate(['legacy_id' => $row['id']], [
                'reference' => (string) Str::ulid(),
                'customer_name' => $row['name'],
                'email' => filled($row['email']) ? $row['email'] : null,
                'phone' => $row['phone'],
                'subject' => $row['subject'],
                'topic' => $row['product_id'] === null ? 'other' : 'parts',
                'message' => $this->html->text($row['message']),
                'status' => match ($row['status']) {
                    'PROCESSED' => 'contacted',
                    'REJECTED' => 'closed',
                    default => 'new',
                },
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
            ]);

            if (! $request->wasRecentlyCreated) {
                continue;
            }

            $count++;
            $product = $products[$row['product_id']]['product'] ?? null;
            if ($product) {
                $request->items()->create([
                    'product_id' => $product->id, 'product_name' => $product->name,
                    'sku' => $product->sku, 'quantity' => 1,
                ]);
            }
        }

        return $count;
    }

    private function importOrders(array $rows, array $items, array $products): int
    {
        $count = 0;
        $lines = collect($items)->groupBy('order_id');

        foreach ($rows as $row) {
            if (strtoupper($row['currency']) !== 'VND') {
                throw new RuntimeException('Dump chứa đơn dùng ngoại tệ. Chưa thực hiện quy đổi.');
            }

            $address = json_decode($row['shipping_address'] ?? '{}', true, flags: JSON_THROW_ON_ERROR) ?? [];
            $shippingAddress = collect(['address1', 'address2', 'city', 'state', 'postalCode', 'country'])
                ->map(fn (string $key) => $address[$key] ?? null)->filter()->unique()->join(', ');

            $order = Order::firstOrCreate(['legacy_id' => $row['id']], [
                'number' => $row['order_number'],
                'customer_name' => $row['customer_name'],
                'email' => $row['customer_email'],
                'phone' => $row['customer_phone'],
                'shipping_address' => $shippingAddress ?: null,
                'notes' => $this->html->text($row['customer_notes'] ?? $row['notes']),
                'status' => strtolower($row['status']),
                'payment_status' => strtolower($row['payment_status']),
                'subtotal_vnd' => $this->historicalAmount($row['subtotal']),
                'discount_vnd' => $this->historicalAmount($row['discount_amount']),
                'shipping_vnd' => $this->historicalAmount($row['shipping_cost']),
                'tax_vnd' => $this->historicalAmount($row['tax_amount']),
                'total_vnd' => $this->historicalAmount($row['total_amount']),
                'paid_vnd' => $this->historicalAmount($row['amount_paid']),
                'ordered_at' => $row['order_date'],
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
            ]);

            if ($order->wasRecentlyCreated) {
                $count++;
                $order->items()->createMany($lines->get($row['id'], collect())->map(fn (array $item) => [
                    'product_id' => $products[$item['product_id']]['product']->id ?? null,
                    'product_name' => $item['product_name'],
                    'sku' => $item['product_sku'],
                    'quantity' => (int) $item['quantity'],
                    'unit_price_vnd' => $this->historicalAmount($item['unit_price']),
                    'total_vnd' => $this->historicalAmount($item['total_price']),
                ])->all());
            }
        }

        return $count;
    }

    private function importArticles(array $rows, array $translations): int
    {
        $count = 0;
        $vi = collect($translations)->where('locale', 'vi')->keyBy('post_id');
        foreach ($rows as $row) {
            $translation = $vi->get($row['id']);
            if ($translation === null) {
                continue;
            }

            $slug = $this->slug($translation['slug'], 'bài viết');
            $article = Article::firstOrCreate(['legacy_id' => $row['id']], [
                'title' => $translation['title'],
                'slug' => $slug,
                'summary' => $this->html->text($translation['excerpt']),
                'body' => $this->html->clean($translation['content']),
                'image_path' => config("legacy-catalog.article_covers.{$slug}"),
                'seo_title' => $translation['meta_title'] ?? $row['meta_title'],
                'seo_description' => $this->html->text($translation['meta_description'] ?? $row['meta_description']),
                'published_at' => $row['status'] === 'published' ? ($row['published_at'] ?? $row['created_at']) : null,
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
            ]);
            $count += (int) $article->wasRecentlyCreated;
        }

        return $count;
    }

    private function slug(?string $slug, string $label): string
    {
        if ($slug === null || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) !== 1) {
            throw new RuntimeException("Slug {$label} nguồn không hợp lệ.");
        }

        return $slug;
    }

    private function httpsUrl(?string $url): ?string
    {
        $url = $url === null ? null : str_replace(' ', '%20', trim($url));

        return filled($url) && mb_strlen($url) <= 2048
            && parse_url($url, PHP_URL_SCHEME) === 'https' && filter_var($url, FILTER_VALIDATE_URL)
            ? $url : null;
    }

    private function historicalAmount(string $amount): string
    {
        if (preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $amount) !== 1) {
            throw new RuntimeException('Số tiền của đơn hàng nguồn không hợp lệ.');
        }

        return $amount;
    }

    private function vnd(string $amount): int
    {
        if (preg_match('/^(\d{1,14})(?:\.0{1,2})?$/D', $amount, $parts) !== 1) {
            throw new RuntimeException('Dump có số tiền VND lẻ hoặc ngoài khoảng hỗ trợ.');
        }

        return (int) $parts[1];
    }
}
