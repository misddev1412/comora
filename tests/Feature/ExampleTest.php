<?php

use App\Admin\AdminAppearance;
use App\Models\AdminTheme;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\StorefrontMenu;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Storefront\Storefront;
use App\Storefront\StorefrontMenus;
use Database\Seeders\FillProductDescriptionsSeeder;
use Database\Seeders\RestoreDemoCategoriesSeeder;
use Filament\Panel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->category = Category::create(['name' => 'Lọc gió', 'slug' => 'loc-gio']);
    $this->product = Product::create([
        'category_id' => $this->category->id,
        'name' => 'Lọc gió SA-1026',
        'slug' => 'loc-gio-sa-1026',
        'sku' => 'SA-1026',
        'price_vnd' => 400000,
        'is_published' => true,
    ]);
});

it('renders the storefront, product metadata and public links from the database', function () {
    $this->get('/')->assertOk()
        ->assertSee('Lọc gió SA-1026')
        ->assertSee('rel="canonical"', false)
        ->assertSee('/san-pham/loc-gio-sa-1026');

    $this->get('/danh-muc/loc-gio')->assertOk()->assertSee('Lọc gió SA-1026');
    $this->get('/san-pham/loc-gio-sa-1026')->assertOk()
        ->assertSee('application/ld+json', false)
        ->assertSee('"priceCurrency":"VND"', false);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->streamedContent();
    expect($sitemap)->toContain('/san-pham/loc-gio-sa-1026');

    $this->product->update(['is_published' => false]);
    $this->get('/san-pham/loc-gio-sa-1026')->assertNotFound();
    expect($this->get('/sitemap.xml')->streamedContent())->not->toContain('/san-pham/loc-gio-sa-1026');
});

it('fills missing catalog copy without replacing existing editorial content', function () {
    $this->product->update(['summary' => $this->product->name, 'description_html' => '<p>Nội dung đã biên tập.</p>']);
    $timer = Product::create([
        'category_id' => $this->category->id,
        'name' => 'Timer - Hẹn giờ bugi đánh lửa',
        'slug' => 'timer-hen-gio-bugi-danh-lua',
        'is_published' => true,
    ]);
    $draft = Product::create([
        'category_id' => $this->category->id,
        'name' => 'Kèn (còi) xe nâng',
        'slug' => 'ken-coi-xe-nang',
    ]);

    $this->seed(FillProductDescriptionsSeeder::class);
    expect($this->product->fresh()->summary)->toContain('SA-1026')
        ->and($this->product->fresh()->description_html)->toBe('<p>Nội dung đã biên tập.</p>')
        ->and($timer->fresh()->description_html)->toContain('Gửi ảnh tem timer')
        ->and($draft->fresh()->description_html)->toBeNull();

    $this->get(route('products.show', $timer->slug))->assertOk()
        ->assertSee('Cần đối chiếu trước khi đặt')->assertSee('Bộ hẹn giờ cho mạch điều khiển bugi');
    $timer->update(['summary' => 'Tóm tắt đã duyệt.']);
    $this->seed(FillProductDescriptionsSeeder::class);
    expect($timer->fresh()->summary)->toBe('Tóm tắt đã duyệt.');
});

it('renders themed storefront 404 pages and preserves JSON errors', function (string $theme) {
    StorefrontSetting::create(['id' => 1, 'theme' => $theme]);

    foreach (['/khong-co-trang-nay', '/san-pham/phu-tung-khong-ton-tai', '/danh-muc/khong-co-danh-muc', '/tin-tuc/khong-co-bai-viet'] as $url) {
        $this->get($url)->assertNotFound()
            ->assertSee('data-theme="'.$theme.'"', false)
            ->assertSee('Không tìm thấy trang')
            ->assertSee('name="robots" content="noindex,follow"', false)
            ->assertSee('action="'.route('products.index').'"', false)
            ->assertSee('Về trang chủ');
    }

    $this->getJson('/san-pham/phu-tung-khong-ton-tai')->assertNotFound()->assertJsonStructure(['message']);
    $this->get('/api/khong-co')->assertNotFound()->assertJsonStructure(['message']);
})->with(['forklift', 'classic']);

it('renders themed storefront errors and preserves method and rate limit headers', function (string $theme) {
    StorefrontSetting::create(['id' => 1, 'theme' => $theme]);

    $this->get(route('quote.add', $this->product->slug))
        ->assertStatus(405)->assertHeader('Allow', 'POST')
        ->assertSee('data-theme="'.$theme.'"', false)
        ->assertSee('Thao tác không được hỗ trợ')
        ->assertSee('href="'.route('products.index').'"', false);
    $this->getJson(route('quote.add', $this->product->slug))
        ->assertStatus(405)->assertHeader('Allow', 'POST')->assertJsonStructure(['message']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('quote.submit'))->assertRedirect();
    }

    $this->post(route('quote.submit'))
        ->assertStatus(429)->assertHeader('Retry-After')
        ->assertSee('data-theme="'.$theme.'"', false)
        ->assertSee('Bạn đã gửi quá nhiều yêu cầu')
        ->assertSee('href="'.route('quote.show').'"', false);
    $this->postJson(route('quote.submit'))
        ->assertStatus(429)->assertHeader('Retry-After')->assertJsonStructure(['message']);
})->with(['forklift', 'classic']);

it('lets shoppers reopen the quote form after their session expires', function (string $theme) {
    StorefrontSetting::create(['id' => 1, 'theme' => $theme]);
    app()->instance('env', 'local');

    $this->post(route('quote.submit'))
        ->assertStatus(419)
        ->assertSee('data-theme="'.$theme.'"', false)
        ->assertSee('Phiên gửi đã hết hạn')
        ->assertSee('href="'.route('quote.show').'"', false);
    $this->postJson(route('quote.submit'))->assertStatus(419)->assertJsonStructure(['message']);
})->with(['forklift', 'classic']);

it('renders storefront system errors without resolving database-backed settings', function () {
    config(['app.debug' => false]);
    $this->app->bind(Storefront::class, fn () => throw new RuntimeException('Storefront settings are unavailable'));
    Route::get('/test/storefront-system-error', fn () => throw new RuntimeException('Internal error details'));
    Route::get('/test/storefront-maintenance', fn () => abort(503, '', ['Retry-After' => '60']));

    $this->get('/test/storefront-system-error')
        ->assertStatus(500)
        ->assertSee('Đã xảy ra lỗi hệ thống')
        ->assertSee('Về trang chủ')
        ->assertDontSee('Internal error details');
    $this->getJson('/test/storefront-system-error')
        ->assertStatus(500)->assertJsonStructure(['message']);

    $this->get('/test/storefront-maintenance')
        ->assertStatus(503)->assertHeader('Retry-After', '60')
        ->assertSee('Cửa hàng tạm thời gián đoạn')
        ->assertSee('name="robots" content="noindex,follow"', false);
    $this->getJson('/test/storefront-maintenance')
        ->assertStatus(503)->assertHeader('Retry-After', '60')->assertJsonStructure(['message']);
});

it('builds home product groups and the sidebar tree from independent category settings', function () {
    $this->category->update(['show_on_home' => true, 'show_in_sidebar' => false]);
    $child = Category::create([
        'name' => 'Lõi lọc', 'slug' => 'loi-loc', 'parent_id' => $this->category->id,
    ]);
    $featured = Product::create([
        'category_id' => $child->id, 'name' => 'Lõi lọc nổi bật', 'slug' => 'loi-loc-noi-bat',
        'is_published' => true, 'is_featured' => true,
    ]);
    Product::create(['category_id' => $child->id, 'name' => 'Lõi lọc bản nháp', 'slug' => 'loi-loc-nhap']);
    $sidebarOnly = Category::create(['name' => 'Thủy lực phụ', 'slug' => 'thuy-luc-phu']);
    Product::create([
        'category_id' => $sidebarOnly->id, 'name' => 'Bơm phụ', 'slug' => 'bom-phu', 'is_published' => true,
    ]);

    foreach (['forklift', 'classic'] as $theme) {
        StorefrontSetting::updateOrCreate(['id' => 1], ['theme' => $theme]);
        $this->app->forgetScopedInstances();
        $this->get('/')->assertOk()
            ->assertSee('data-category-group="loc-gio"', false)
            ->assertDontSee('data-category-group="thuy-luc-phu"', false)
            ->assertDontSee('Lõi lọc bản nháp')
            ->assertViewHas('homeCategoryGroups', fn ($groups) => $groups->first()['products']->modelKeys()
                === [$featured->id, $this->product->id])
            ->assertViewHas('categories', fn ($categories) => $categories->modelKeys() === [$sidebarOnly->id]);
    }

    $this->category->update(['show_in_sidebar' => true]);
    $child->update(['show_in_sidebar' => false]);
    $this->get('/phu-tung')->assertOk()->assertViewHas('categories', fn ($categories) => $categories
        ->firstWhere('id', $this->category->id)->children->isEmpty());
    $this->get('/danh-muc/loi-loc')->assertOk()->assertSee('Lõi lọc nổi bật');
});

it('restores the demo category tree and sidebar without replacing existing records', function () {
    $engine = Category::create(['name' => 'Động cơ đang bán', 'slug' => 'dong-co']);
    $this->product->update(['category_id' => $engine->id]);
    StorefrontMenu::create(['theme' => 'forklift', 'items' => [
        'footer' => [['label' => 'Liên hệ', 'url' => '/lien-he']],
    ]]);

    $this->seed(RestoreDemoCategoriesSeeder::class);
    $this->seed(RestoreDemoCategoriesSeeder::class);
    $menu = StorefrontMenu::findOrFail('forklift');
    $this->assertSame('/lien-he', $menu->items['footer'][0]['url']);
    $directory = $menu->items['header'][0]['children'];
    $this->assertSame($engine->id, $directory[0]['target_id']);
    $this->assertSame('Động cơ đang bán', $engine->fresh()->name);
    $this->assertSame($engine->id, $this->product->fresh()->category_id);
    $this->assertCount(18, $directory);
    $this->assertCount(21, $directory[0]['children']);

    $child = Category::whereSlug('bo-dau-xy-lanh')->sole();
    $this->assertSame($engine->id, $child->parent_id);
    $this->get('/')->assertOk()->assertSeeInOrder(['Động cơ đang bán', 'Bộ đầu xy-lanh', 'Mâm bánh xe', 'Xe nâng pallet điện']);
    $this->get('/danh-muc/bo-dau-xy-lanh')->assertOk();
});

it('renders an ordered product gallery with legacy images and playable video', function () {
    $this->product->update([
        'image_path' => '/catalog/cover.webp',
        'gallery' => [
            '/catalog/cover.webp',
            '/catalog/legacy.webp',
            'https://media.example.test/demo.MP4?version=2',
        ],
    ]);

    $this->get(route('products.show', $this->product->slug))->assertOk()
        ->assertSeeInOrder(['Hình ảnh và video sản phẩm', '/catalog/legacy.webp', '<video src="https://media.example.test/demo.MP4?version=2"'], false);
});

it('finds products by compatible forklift model and omits offers for unpublished prices', function () {
    $brand = Brand::create(['name' => 'Toyota']);
    $model = ForkliftModel::create(['brand_id' => $brand->id, 'code' => '8FD25']);
    $this->product->forkliftModels()->attach($model);
    $this->product->update(['price_vnd' => null]);

    $this->get('/phu-tung?q=8fd25')->assertOk()
        ->assertSee('Lọc gió SA-1026')
        ->assertSee('name="robots" content="noindex,follow"', false);
    $this->get('/san-pham/loc-gio-sa-1026')->assertOk()
        ->assertSee('Liên hệ báo giá')
        ->assertDontSee('"offers"', false);
});

it('captures the quoted price and quantity and does not duplicate a retried submission', function () {
    $this->post(route('quote.add', $this->product->slug))->assertRedirect(route('quote.show'));
    $this->patch(route('quote.update', $this->product->id), ['quantity' => 2])->assertRedirect();
    $this->get(route('quote.show'))->assertOk()->assertSee($this->product->name);

    $data = [
        'reference' => session('quote.reference'),
        'customer_name' => 'Người mua thử',
        'phone' => '090 123 4567',
        'topic' => 'parts',
    ];

    $this->post(route('quote.submit'), $data)->assertRedirect(route('quote.show'));
    $this->post(route('quote.submit'), $data)->assertRedirect(route('quote.show'));
    $quote = QuoteRequest::where('reference', $data['reference'])->sole();

    expect($quote->items()->sole())
        ->product_name->toBe('Lọc gió SA-1026')
        ->quantity->toBe(2)
        ->price_vnd->toBe(400000);
    $this->get(route('quote.show'))->assertSee('Đã nhận yêu cầu')->assertSee($data['reference']);
});

it('submits contact and cart forms opened in separate tabs with independent references', function () {
    $this->post(route('quote.add', $this->product->slug))->assertRedirect();
    $quoteReference = $this->getJson(route('quote.show'))->assertOk()->json('reference');
    $this->get(route('home'))->assertOk()->assertDontSee('name=reference value="'.$quoteReference.'"', false);
    $contactReference = session('contact.reference');

    $contact = [
        'reference' => $contactReference,
        'inquiry_only' => true,
        'customer_name' => 'Khách liên hệ',
        'phone' => '0901234567',
        'topic' => 'service',
        'message' => 'Tư vấn bảo trì',
    ];
    $cart = [
        'reference' => $quoteReference,
        'customer_name' => 'Khách gửi giỏ',
        'phone' => '0901234567',
        'topic' => 'parts',
    ];

    $contactResponse = $this->postJson(route('quote.submit'), $contact)->assertOk()->assertJsonPath('reference', $contactReference);
    $nextContactReference = $contactResponse->json('next_reference');
    expect($nextContactReference)->toBe(session('contact.reference'))->not->toBe($contactReference);
    $this->getJson(route('quote.show'))->assertJsonPath('reference', $quoteReference)->assertJsonPath('count', 1);

    $this->post(route('quote.submit'), $cart)->assertRedirect(route('quote.show'))
        ->assertSessionHas('quote.submitted', $quoteReference);
    $this->getJson(route('quote.show'))->assertJsonPath('count', 0);
    $this->postJson(route('quote.submit'), $contact)->assertExactJson([
        'reference' => $contactReference,
        'next_reference' => $nextContactReference,
    ]);
    $this->postJson(route('quote.submit'), $cart)->assertExactJson(['reference' => $quoteReference]);
    $this->postJson(route('quote.submit'), array_replace($cart, ['reference' => $contactReference]))
        ->assertUnprocessable()->assertJsonValidationErrors('cart');

    $contactRequest = QuoteRequest::where('reference', $contactReference)->sole();
    expect($contactRequest->message)->toBe('Tư vấn bảo trì')
        ->and($contactRequest->items()->count())->toBe(0);
    $quoteRequest = QuoteRequest::where('reference', $quoteReference)->sole();
    expect($quoteRequest->customer_name)->toBe('Khách gửi giỏ')
        ->and($quoteRequest->items()->sole()->sku)->toBe($this->product->sku);
});

it('allows only designated admins to use the admin panel', function () {
    $panel = Panel::make()->id('admin');
    $user = new User;
    expect($user->canAccessPanel($panel))->toBeFalse();

    $user->is_admin = true;
    expect($user->canAccessPanel($panel))->toBeTrue();
});

it('uses the approved theme by default and applies saved appearance options', function () {
    $this->get('/')->assertOk()
        ->assertSee('data-theme="forklift"', false)
        ->assertSee('Góc xe nâng MGA')
        ->assertSee('class="part-link"', false)
        ->assertSee(route('products.show', $this->product->slug));

    StorefrontSetting::create([
        'id' => 1,
        'theme' => 'classic',
        'options' => ['name' => 'Cửa hàng thử', 'hero_title' => 'Tiêu đề tùy chỉnh'],
    ]);

    $this->app->forgetScopedInstances();

    $this->get('/')->assertOk()
        ->assertSee('data-theme="classic"', false)
        ->assertSee('Cửa hàng thử')
        ->assertSee('Tiêu đề tùy chỉnh');
    $this->get('/san-pham/loc-gio-sa-1026')->assertOk()
        ->assertSee('Lọc gió SA-1026 | Cửa hàng thử')
        ->assertSee('application/ld+json', false);
});

it('keeps admin themes separate and supports following the storefront preset', function () {
    $settings = StorefrontSetting::create(['id' => 1, 'theme' => 'classic']);
    expect((new AdminAppearance(new Storefront))->preset)->toBe('classic');
    $settings->update(['theme' => 'forklift', 'options' => ['name' => 'Cửa hàng thử']]);
    $following = new AdminAppearance(new Storefront);
    expect($following->followsStorefront)->toBeTrue()
        ->and($following->preset)->toBe('forklift')
        ->and($following->settings['brand'])->toBe('Cửa hàng thử');

    $settings->update(['theme' => 'classic', 'options' => ['admin_theme' => Storefront::FOLLOW_STOREFRONT]]);
    expect((new AdminAppearance(new Storefront))->preset)->toBe('classic');

    AdminTheme::create([
        'name' => 'Cam nhạt',
        'settings' => ['accent' => '#884421', 'brand' => 'Quản trị mẫu'],
        'is_active' => true,
    ]);

    $appearance = new AdminAppearance(new Storefront);
    expect($appearance->settings['accent'])->toBe('#884421')
        ->and($appearance->label())->toBe('Cam nhạt')
        ->and((new Storefront)->theme)->toBe('classic');
});

it('renders the published admin theme when an active theme has newer draft settings', function () {
    $theme = AdminTheme::create([
        'name' => 'Theme đang dùng',
        'settings' => ['accent' => '#884421', 'brand' => 'Quản trị mẫu'],
        'is_active' => true,
    ]);

    $theme->published_settings = $theme->settings + ['name' => $theme->name];
    $theme->update([
        'name' => 'Theme mới',
        'settings' => ['accent' => '#216488', 'brand' => 'Quản trị mới'],
    ]);

    $published = new AdminAppearance(new Storefront);
    expect($theme->fresh()->settings['accent'])->toBe('#216488')
        ->and($published->settings['accent'])->toBe('#884421')
        ->and($published->settings['brand'])->toBe('Quản trị mẫu')
        ->and($published->label())->toBe('Theme đang dùng');

    $theme->published_settings = $theme->settings + ['name' => $theme->name];
    $theme->save();

    $published = new AdminAppearance(new Storefront);
    expect($published->settings['accent'])->toBe('#216488')
        ->and($published->settings['brand'])->toBe('Quản trị mới')
        ->and($published->label())->toBe('Theme mới');
});

it('renders the saved navigation only for its own storefront theme', function () {
    StorefrontMenu::create(['theme' => 'classic', 'items' => [
        'header' => [['label' => 'Bài viết Classic', 'url' => '/tin-tuc']],
        'footer' => [],
    ]]);

    $this->get('/')->assertOk()
        ->assertSee('Hướng dẫn thanh toán')
        ->assertDontSee('Bài viết Classic');

    StorefrontSetting::create(['id' => 1, 'theme' => 'classic']);
    $this->app->forgetScopedInstances();

    $this->get('/')->assertOk()
        ->assertSee('href="/tin-tuc"', false)
        ->assertSee('Bài viết Classic')
        ->assertDontSee('Gửi yêu cầu tư vấn');
});

it('restores the home sidebar for legacy forklift menus and honors explicit placement', function () {
    $sidebar = [['label' => 'Danh mục đã lưu', 'url' => '/phu-tung']];
    $menu = StorefrontMenu::create(['theme' => 'forklift', 'items' => ['sidebar' => $sidebar]]);

    $this->get('/')->assertOk()
        ->assertSee('class="directory-sidebar"', false)
        ->assertSee('data-directory', false)
        ->assertSee('Danh mục đã lưu');

    $menu->update(['items' => [
        'header' => [['kind' => StorefrontMenus::DIRECTORY, 'placement' => 'dropdown']],
        'sidebar' => $sidebar,
    ]]);

    $this->get('/')->assertOk()
        ->assertDontSee('class="directory-sidebar"', false)
        ->assertSee('data-directory', false)
        ->assertSee('Danh mục đã lưu');
});

it('shares the default category sidebar across the forklift catalog and product pages', function () {
    foreach (['/', '/phu-tung', '/san-pham/loc-gio-sa-1026'] as $path) {
        $this->get($path)->assertOk()
            ->assertSee('<aside class="directory-sidebar"', false)
            ->assertSee('href="'.route('categories.show', $this->category->slug, false).'"', false);
    }

    StorefrontMenu::create(['theme' => 'forklift', 'items' => [
        'header' => [['kind' => StorefrontMenus::DIRECTORY, 'placement' => 'dropdown']],
    ]]);

    $this->get('/san-pham/loc-gio-sa-1026')->assertOk()
        ->assertDontSee('<aside class="directory-sidebar"', false)
        ->assertSee('data-directory', false);
});

it('finds products by category and links search results to product details', function () {
    $this->category->update(['name' => 'Mục kỹ thuật riêng']);

    $this->get('/phu-tung?q='.urlencode($this->category->name))
        ->assertOk()
        ->assertSee('Kết quả tìm kiếm')
        ->assertSee('class="product-card"', false)
        ->assertSee('href="'.route('products.show', $this->product->slug).'"', false)
        ->assertSee('data-directory', false)
        ->assertSee($this->product->name);
});

it('removes a quote item when the remove button is submitted with a quantity', function () {
    $this->post(route('quote.add', $this->product->slug))->assertRedirect();
    $this->patch(route('quote.update', $this->product->id), ['quantity' => 3, 'remove' => 1])
        ->assertRedirect(route('quote.show'));

    $this->get(route('quote.show'))->assertOk()->assertSee('Giỏ báo giá đang trống');
});

it('resolves a product placeholder for each storefront theme independently', function () {
    $this->get('/san-pham/loc-gio-sa-1026')->assertOk()
        ->assertSee('/catalog/product-placeholder.webp')
        ->assertDontSee('"image":', false);

    $settings = StorefrontSetting::create([
        'id' => 1,
        'theme' => 'classic',
        'options' => ['product_placeholders' => [
            'forklift' => ['mode' => 'custom', 'url' => 'https://example.test/forklift.png'],
            'classic' => ['mode' => 'generic'],
        ]],
    ]);
    $this->app->forgetScopedInstances();

    $this->get('/san-pham/loc-gio-sa-1026')->assertOk()
        ->assertSee('/catalog/product-placeholder-generic.webp')
        ->assertDontSee('https://example.test/forklift.png');

    $settings->update(['theme' => 'forklift']);
    $this->app->forgetScopedInstances();

    $this->get('/san-pham/loc-gio-sa-1026')->assertOk()
        ->assertSee('https://example.test/forklift.png');
});

it('renders formatted category descriptions on both storefronts and keeps metadata plain', function () {
    $this->category->update([
        'description' => '<p>Kiểm tra <strong>áp suất</strong>.</p><ul><li>Thủy lực</li></ul><script>alert("removed")</script>',
    ]);
    $url = route('categories.show', $this->category->slug);

    $this->get($url)->assertOk()
        ->assertSee('<strong>áp suất</strong>', false)
        ->assertSee('<li>Thủy lực</li>', false)
        ->assertDontSee('alert("removed")', false)
        ->assertDontSee('content="Kiểm tra <strong>', false);

    StorefrontSetting::create(['id' => 1, 'theme' => 'classic']);
    $this->app->forgetScopedInstances();

    $this->get($url)->assertOk()->assertSee('<strong>áp suất</strong>', false);

    $this->category->update(['description' => "Thông tin cũ & đối chiếu\nDòng tiếp theo"]);
    $this->get($url)->assertOk()
        ->assertSee('Thông tin cũ &amp; đối chiếu<br>', false)
        ->assertSee('Dòng tiếp theo');
});
