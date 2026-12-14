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
use Filament\Panel;
use Illuminate\Foundation\Testing\DatabaseTransactions;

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

it('finds products by category and uses the MGA catalog component in search', function () {
    $this->category->update(['name' => 'Mục kỹ thuật riêng']);

    $this->get('/phu-tung?q='.urlencode($this->category->name))
        ->assertOk()
        ->assertSee('Kết quả tìm kiếm')
        ->assertSee('class="part-link"', false)
        ->assertSee('id="sidebar"', false)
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
