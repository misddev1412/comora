<?php

use App\Models\Article;
use App\Models\Category;
use App\Models\Product;
use App\Models\StorefrontHomeLayout;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Storefront\HomeLayout;
use App\Storefront\Storefront;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

it('renders the published home layout for its own theme and escapes inline text', function () {
    $settings = StorefrontSetting::create([
        'id' => 1,
        'theme' => 'classic',
        'options' => ['hero_title' => 'Tiêu đề mặc định'],
    ]);

    StorefrontHomeLayout::create([
        'theme' => 'classic',
        'revision' => (string) Str::uuid(),
        'layout' => [
            'order' => ['help', 'hero', 'catalog'],
            'sections' => [
                'hero' => [
                    'background' => '#102030',
                    'color' => '#eeeeee',
                    'colors' => ['title' => '#abcdef'],
                    'text' => ['title' => '<b>Tiêu đề đã xuất bản</b>'],
                ],
            ],
        ],
    ]);

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['data-home-section="help"', 'data-home-section="hero"', 'data-home-section="catalog"'], false)
        ->assertSee('<b>Tiêu đề đã xuất bản</b>')
        ->assertDontSee('<b>Tiêu đề đã xuất bản</b>', false)
        ->assertDontSee('Tiêu đề mặc định')
        ->assertSee('--home-background:#102030', false)
        ->assertSee('--home-section-color:#eeeeee', false)
        ->assertSee('--home-field-color:#abcdef', false)
        ->assertDontSee('data-home-text=', false);

    $settings->update(['theme' => 'forklift']);
    $this->app->forgetScopedInstances();

    $this->get('/')->assertOk()
        ->assertSee('Tiêu đề mặc định')
        ->assertDontSee('Tiêu đề đã xuất bản')
        ->assertDontSee('--home-background:#102030', false);
});

it('keeps live editing on the admin surface', function () {
    $this->get('/live-edit-storefront')->assertNotFound();
    $this->get('/live-edit-storefront/preview')->assertNotFound();
    $this->get('/live-edit-storefront/link-targets/product')->assertNotFound();
    $this->get('/storefront-theme-preview/classic')->assertNotFound();
    $this->putJson('/live-edit-storefront')->assertNotFound();
});

it('finds published link targets by SKU or title in live editing', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));
    $endpoint = '/live-edit-storefront/link-targets';
    $this->getJson("$endpoint/product")->assertForbidden();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $category = Category::create(['name' => 'Phụ tùng thử', 'slug' => 'phu-tung-thu']);
    foreach (range(1, 10) as $index) {
        Product::create([
            'name' => sprintf('Lọc số %02d', $index), 'slug' => "loc-so-$index", 'sku' => "LOC77-$index",
            'category_id' => $category->id, 'is_published' => $index < 10,
        ]);
    }
    Article::create(['title' => 'Bản tin thử', 'slug' => 'ban-tin-thu', 'body' => 'Nội dung', 'published_at' => now()->subMinute()]);
    Article::create(['title' => 'Bản tin sắp đăng', 'slug' => 'ban-tin-sap-dang', 'body' => 'Nội dung', 'published_at' => now()->addDay()]);

    $this->getJson("$endpoint/product?q=LOC77&page=2")->assertOk()
        ->assertJsonCount(1, 'items')->assertJsonPath('items.0.path', '/san-pham/loc-so-9')
        ->assertJsonPath('items.0.detail', $category->name)->assertJsonPath('lastPage', 2);
    $this->getJson("$endpoint/article?q=".rawurlencode('Bản tin'))->assertOk()
        ->assertJsonCount(1, 'items')->assertJsonPath('items.0.path', '/tin-tuc/ban-tin-thu');
    $this->getJson("$endpoint/unknown")->assertNotFound();
});

it('publishes service cards with configurable icons and external links', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $payload = [
        'theme' => 'forklift',
        'revision' => null,
        'layout' => [
            'order' => ['services'],
            'sections' => ['services' => ['items' => [[
                'title' => 'Đặt lịch', 'description' => 'Chọn ngày', 'icon' => 'phone',
                'link_type' => 'external', 'url' => '/phu-tung',
            ]]]],
        ],
    ];

    $this->putJson('/live-edit-storefront', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('layout.sections.services.items.0.url');
    $payload['layout']['sections']['services']['items'][0]['url'] = 'https://example.test/booking';
    $this->putJson('/live-edit-storefront', $payload)->assertOk();
    $this->get('/')->assertOk()
        ->assertSee('data-i="phone"', false)
        ->assertSee('href="https://example.test/booking"', false)
        ->assertSee('rel="noopener noreferrer"', false)
        ->assertSee('Đặt lịch');
});

it('paginates category previews and publishes hotline and floating button settings', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));
    $this->getJson('/live-edit-storefront/categories')->assertForbidden();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    foreach (range(1, 10) as $index) {
        Category::create(['name' => "Nhóm lọc {$index}", 'slug' => "nhom-loc-{$index}"]);
    }
    $this->getJson('/live-edit-storefront/categories?q=nhom-loc&page=2')
        ->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('lastPage', 2)
        ->assertJsonStructure(['items' => [['id', 'name', 'parent', 'path', 'count', 'image']]]);
    $category = Category::whereSlug('nhom-loc-1')->sole();
    Product::create(['name' => 'Bộ lọc để xem', 'slug' => 'bo-loc-xem', 'category_id' => $category->id, 'is_published' => true]);
    $this->get("/live-edit-storefront/categories/{$category->id}/preview")->assertOk()
        ->assertSee('data-category-group="nhom-loc-1"', false)->assertSee('Bộ lọc để xem');
    $this->get('/live-edit-storefront/preview')->assertOk()
        ->assertDontSee('id="catalog-item-category-', false);

    $this->putJson('/live-edit-storefront', [
        'theme' => 'forklift',
        'revision' => null,
        'layout' => [
            'order' => ['phones'],
            'sections' => ['phones' => ['items' => [['name' => 'Tư vấn', 'number' => '0912 345 678']]]],
            'dock' => ['side' => 'left', 'first' => 'phone', 'offset' => 35],
        ],
    ])->assertOk();
    $this->get('/')->assertOk()->assertSee('href="tel:0912345678"', false)
        ->assertSee('data-dock-side="left" data-dock-first="phone"', false)
        ->assertSee('--dock-offset: 35px', false);
});

it('uses the published primary hotline on product and tracking pages in both themes', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $setting = StorefrontSetting::create(['id' => 1, 'theme' => 'forklift']);
    $category = Category::create(['name' => 'Phụ tùng', 'slug' => 'hotline-links']);
    $product = Product::create(['name' => 'Bộ lọc cho trang hotline', 'slug' => 'hotline-filter', 'category_id' => $category->id, 'is_published' => true]);
    $phone = ['name' => 'Kho', 'number' => '0901 234 567'];
    $saved = StorefrontHomeLayout::create([
        'theme' => 'forklift', 'revision' => Str::uuid(),
        'layout' => ['order' => ['phones'], 'sections' => ['phones' => ['items' => [$phone]]]],
    ]);

    $this->putJson('/live-edit-storefront', [
        'theme' => 'forklift', 'revision' => $saved->revision,
        'layout' => ['order' => ['hero'], 'sections' => []],
    ])->assertOk();
    expect($saved->fresh()->layout['sections']['phones']['items'])->toBe([$phone]);

    foreach (['forklift', 'classic'] as $theme) {
        $setting->update(['theme' => $theme]);
        $this->app->forgetScopedInstances();
        $this->get('/san-pham/'.$product->slug)->assertOk()
            ->assertSee('href="tel:0901234567">Gọi tư vấn</a>', false)->assertDontSee('84938302308');
        $this->get('/tra-cuu-don-hang')->assertOk()
            ->assertSee('href="tel:0901234567">Gọi 0901 234 567</a>', false)->assertDontSee('84938302308');
    }
});

it('renders header, body and footer hotlines independently and preserves them when publishing content', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $setting = StorefrontSetting::create(['id' => 1, 'theme' => 'forklift']);
    $header = [['name' => 'Đầu trang riêng', 'number' => '0901 111 111']];
    $body = [['name' => 'Nội dung riêng', 'number' => '0902 222 222']];
    $footer = [['name' => 'Chân trang riêng', 'number' => '0903 333 333']];
    $saved = StorefrontHomeLayout::create([
        'theme' => 'forklift', 'revision' => Str::uuid(),
        'layout' => ['order' => ['contact'], 'sections' => ['phones' => ['items' => $body]],
            'contact_phones' => ['header' => $header, 'footer' => $footer]],
    ]);

    $this->get('/')->assertOk()->assertSeeInOrder([
        'id=salesList', 'tel:0901111111', 'id="contact"', 'tel:0902222222', 'id=numbers', 'tel:0903333333',
    ], false);

    $nextBody = [['name' => 'Nội dung sau xuất bản', 'number' => '0904 444 444']];
    $this->putJson('/live-edit-storefront', [
        'theme' => 'forklift', 'revision' => $saved->revision,
        'layout' => ['order' => ['contact'], 'sections' => ['phones' => ['items' => $nextBody]]],
    ])->assertOk();
    expect($saved->fresh()->layout['contact_phones']['header'])->toBe($header)
        ->and($saved->fresh()->layout['contact_phones']['footer'])->toBe($footer)
        ->and($saved->fresh()->layout['sections']['phones']['items'])->toBe($nextBody);

    foreach (['forklift', 'classic'] as $theme) {
        $setting->update(['theme' => $theme]);
        $this->app->forgetScopedInstances();
        $this->get('/tra-cuu-don-hang')->assertOk()
            ->assertSeeInOrder(['tel:0901111111', 'tel:0904444444', 'tel:0903333333'], false)
            ->assertDontSee('tel:0902222222');
    }
});

it('displays footer contacts and maps in both themes and keeps settings when publishing home content', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $settings = StorefrontSetting::create(['id' => 1, 'theme' => 'forklift']);
    $saved = StorefrontHomeLayout::create([
        'theme' => 'forklift', 'revision' => Str::uuid(),
        'layout' => ['order' => ['hero'], 'footer_details' => [
            'company_name' => 'MGA & Kho',
            'tax_code' => null,
            'address' => '55 Địa chỉ đăng ký mới',
            'office_address' => '37 Văn phòng mới',
            'email' => 'contact@example.test',
            'map_url' => 'https://maps.app.goo.gl/OfficeQA',
            'map_embed_url' => null,
        ]],
    ]);
    $footer = $saved->layout['footer_details'];

    $this->putJson('/live-edit-storefront', [
        'theme' => 'forklift', 'revision' => $saved->revision,
        'layout' => ['order' => ['hero'], 'sections' => []],
    ])->assertOk();
    expect($saved->fresh()->layout['footer_details'])->toEqual($footer);

    foreach (['forklift', 'classic'] as $theme) {
        $settings->update(['theme' => $theme]);
        $this->app->forgetScopedInstances();
        $this->get('/')->assertOk()
            ->assertSee('MGA & Kho')
            ->assertSee('55 Địa chỉ đăng ký mới')
            ->assertSee('37 Văn phòng mới')
            ->assertSee('mailto:contact@example.test', false)
            ->assertSee('https://maps.app.goo.gl/OfficeQA', false)
            ->assertSee('https://www.google.com/maps?q='.rawurlencode('37 Văn phòng mới').'&amp;output=embed', false)
            ->assertDontSee('0319335970');
    }

    $fresh = $saved->fresh();
    $fresh->update(['layout' => array_replace($fresh->layout, [
        'footer_details' => ['show_map' => false, ...$footer],
    ])]);
    $this->app->forgetScopedInstances();
    $this->get('/')->assertOk()->assertDontSee('Mở Google Maps')->assertDontSee('Bản đồ văn phòng');
});

it('accepts sparse overrides and rejects unknown fields, invalid colors and duplicate sections', function () {
    $home = new HomeLayout('classic');
    $layout = [
        'order' => ['help', 'hero', 'catalog'],
        'sections' => ['hero' => ['text' => ['title' => 'Tiêu đề mới']]],
    ];

    expect(Validator::make(['layout' => $layout], $home->rules())->passes())->toBeTrue();

    $layout['order'] = ['hero', 'hero', 'catalog'];
    $layout['sections']['hero']['color'] = 'red; color: black';
    $layout['sections']['hero']['text']['unexpected'] = 'Nội dung ngoài danh sách';
    $errors = Validator::make(['layout' => $layout], $home->rules())->errors();

    expect($errors->has(['layout.order.0', 'layout.sections.hero.color', 'layout.sections.hero.text']))->toBeTrue();
});

it('validates and renders published block data on the storefront', function () {
    $home = new HomeLayout('forklift');
    $layout = [
        'order' => array_keys($home->sections),
        'sections' => [
            'hero' => ['data' => ['image' => 'https://example.test/hero.webp', 'contact-url' => '/tu-van']],
            'phones' => ['data' => ['name-1' => 'Tư vấn thử', 'number-1' => '+84 911 222 333']],
            'videos' => ['data' => ['title-2' => '<b>Video mới</b>']],
        ],
    ];

    expect(Validator::make(['layout' => $layout], $home->rules())->passes())->toBeTrue();

    StorefrontHomeLayout::create([
        'theme' => 'forklift',
        'revision' => (string) Str::uuid(),
        'layout' => $layout,
    ]);

    $this->get('/')->assertOk()
        ->assertSee('src="https://example.test/hero.webp"', false)
        ->assertSee('href="/tu-van"', false)
        ->assertSee('href="tel:+84911222333"', false)
        ->assertSee('<b>Video mới</b>')
        ->assertDontSee('<b>Video mới</b>', false)
        ->assertDontSee('data-home-data-section=', false);

    $layout['sections']['hero']['data']['contact-url'] = '//example.test';
    $layout['sections']['hero']['data']['image'] = 'javascript:alert(1)';
    $layout['sections']['phones']['data']['number-1'] = '1-------';

    expect(Validator::make(['layout' => $layout], $home->rules())->errors()->has([
        'layout.sections.hero.data.contact-url',
        'layout.sections.hero.data.image',
        'layout.sections.phones.data.number-1',
    ]))->toBeTrue();
});

it('keeps existing item overrides and renders ordered and empty published lists', function () {
    $layout = [
        'order' => array_keys(config('storefront-home.forklift')),
        'sections' => [
            'phones' => ['data' => ['name-1' => 'Hotline đã lưu', 'number-1' => '+84 911 222 333']],
        ],
    ];
    $saved = StorefrontHomeLayout::create([
        'theme' => 'forklift',
        'revision' => (string) Str::uuid(),
        'layout' => $layout,
    ]);

    $home = new HomeLayout('forklift');
    expect($home->items('phones')[0])->toBe(['name' => 'Hotline đã lưu', 'number' => '+84 911 222 333']);

    $layout['sections']['phones']['items'] = [
        ['name' => 'Tư vấn kỹ thuật', 'number' => '0901 123 456'],
        ['name' => 'Tư vấn hợp đồng', 'number' => '0902 234 567'],
    ];
    $layout['sections']['videos']['items'] = [];
    $layout['sections']['reviews']['items'] = [];
    $layout['sections']['brands']['items'] = [
        ['name' => 'Đối tác kiểm thử', 'image' => '/themes/forklift/a36.webp'],
    ];
    expect(Validator::make(['layout' => $layout], $home->rules())->passes())->toBeTrue();

    $saved->update(['layout' => $layout]);
    $this->get('/')->assertOk()
        ->assertSeeInOrder(['Tư vấn kỹ thuật', 'Tư vấn hợp đồng'])
        ->assertDontSee('Hotline đã lưu')
        ->assertDontSee('Động cơ Isuzu & bơm thủy lực')
        ->assertDontSee('Nguyễn Minh Tuấn')
        ->assertSee('Đối tác kiểm thử');

    $layout['sections']['phones']['items'][0]['number'] = '1--------';
    $layout['sections']['brands']['items'][0]['image'] = ['unexpected'];
    $layout['sections']['reviews']['items'] = array_fill(0, HomeLayout::ITEM_LIMIT + 1, [
        'name' => 'Khách hàng', 'quote' => 'Nhận xét', 'image' => '/themes/forklift/review-1.webp',
    ]);
    expect(Validator::make(['layout' => $layout], $home->rules())->errors()->has([
        'layout.sections.phones.items.0.number',
        'layout.sections.brands.items.0.image',
        'layout.sections.reviews.items',
    ]))->toBeTrue();
});

it('renders the chosen section types in order and excludes hidden and removed blocks', function () {
    $home = new HomeLayout('forklift');
    expect($home->renderedSections(false))->not->toContain('text', 'image');

    $layout = [
        'order' => ['text', 'video', 'hero', 'image'],
        'sections' => [
            'text' => ['text' => ['title' => 'Khối văn bản kiểm thử']],
            'videos' => ['hidden' => true, 'text' => ['title' => 'Video đang ẩn']],
            'image' => ['data' => ['image' => 'https://example.test/banner.webp']],
        ],
    ];

    expect(Validator::make(['layout' => $layout], $home->rules())->fails())->toBeTrue();
    $layout['order'][1] = 'videos';
    expect(Validator::make(['layout' => $layout], $home->rules())->passes())->toBeTrue();

    $saved = StorefrontHomeLayout::create([
        'theme' => 'forklift',
        'revision' => (string) Str::uuid(),
        'layout' => $layout,
    ]);

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['data-home-section="text"', 'data-home-section="hero"', 'data-home-section="image"'], false)
        ->assertSee('Khối văn bản kiểm thử')
        ->assertSee('https://example.test/banner.webp')
        ->assertSee(route('products.index'))
        ->assertDontSee('data-home-section="catalog"', false)
        ->assertDontSee('id="forklift-products"', false)
        ->assertDontSee('Video đang ẩn');

    expect((new HomeLayout('forklift'))->text('videos', 'title', 'Video'))->toBe('Video đang ẩn');

    $empty = ['order' => [], 'sections' => []];
    expect(Validator::make(['layout' => $empty], $home->rules())->passes())->toBeTrue();
    $saved->update(['layout' => $empty]);
    $this->get('/')->assertOk()->assertDontSee('data-home-section=', false);
});

it('keeps repeatable blocks independent and only accepts instance ids for supported types', function () {
    $layout = [
        'order' => ['text', 'image--112233445566', 'text--aabbccddeeff', 'image'],
        'sections' => [
            'text' => ['text' => ['title' => 'Văn bản thứ nhất'], 'color' => '#123456'],
            'image--112233445566' => ['data' => ['image' => 'https://example.test/anh-hai.webp']],
            'text--aabbccddeeff' => ['text' => ['title' => 'Văn bản thứ hai'], 'background' => '#123abc'],
            'image' => ['data' => ['image' => 'https://example.test/anh-mot.webp']],
        ],
    ];

    $home = new HomeLayout('forklift');
    expect(Validator::make(['layout' => $layout], $home->rules($layout['order']))->passes())->toBeTrue();
    $saved = StorefrontHomeLayout::create([
        'theme' => 'forklift',
        'revision' => (string) Str::uuid(),
        'layout' => $layout,
    ]);

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['Văn bản thứ nhất', 'https://example.test/anh-hai.webp', 'Văn bản thứ hai', 'https://example.test/anh-mot.webp'])
        ->assertSee('data-home-section="text--aabbccddeeff"', false)
        ->assertSee('--home-background:#123abc', false);

    $layout['sections']['text--aabbccddeeff']['hidden'] = true;
    $saved->update(['layout' => $layout]);
    $this->get('/')->assertOk()->assertSee('Văn bản thứ nhất')->assertDontSee('Văn bản thứ hai');

    $layout['order'][] = 'unknown--aabbccddeeff';
    $layout['order'][] = 'text--aabbccddeeff';
    $layout['sections']['image--112233445566']['data']['image'] = 'javascript:alert(1)';
    expect(Validator::make(['layout' => $layout], $home->rules($layout['order']))->errors()->has([
        'layout.order.4',
        'layout.order.5',
        'layout.sections.image--112233445566.data.image',
    ]))->toBeTrue();
});

it('renders copies of list sections with their own content and ordered items', function () {
    $types = ['phones', 'videos', 'brands', 'reviews'];
    $home = new HomeLayout('forklift');
    $layout = ['order' => [], 'sections' => []];

    foreach ($types as $type) {
        $copy = $type.'--112233445566';
        array_push($layout['order'], $type, $copy);
        $layout['sections'][$copy] = ['background' => '#223344', 'items' => array_reverse($home->items($type))];
    }
    $layout['sections']['videos--112233445566']['text'] = ['title' => 'Video nhân bản'];

    expect(Validator::make(['layout' => $layout], $home->rules($layout['order']))->passes())->toBeTrue();
    StorefrontHomeLayout::create([
        'theme' => 'forklift',
        'revision' => (string) Str::uuid(),
        'layout' => $layout,
    ]);

    $published = new HomeLayout('forklift');
    expect($published->items('phones')[0]['name'])->toBe('Mr An')
        ->and($published->items('phones--112233445566')[0]['name'])->toBe('Trà My');

    $response = $this->get('/')->assertOk()
        ->assertSee('Video nhân bản')
        ->assertSee('data-item-list="phones--112233445566"', false)
        ->assertSee('data-item-list="reviews--112233445566"', false)
        ->assertSee('data-item-list="brands--112233445566"', false)
        ->assertSee('data-item-list="videos--112233445566"', false);
    expect(substr_count($response->getContent(), 'id="video"'))->toBe(1)
        ->and(substr_count($response->getContent(), 'id="partners"'))->toBe(1);

    $layout['sections']['videos--112233445566']['items'][0]['source'] = 'javascript:alert(1)';
    expect(Validator::make(['layout' => $layout], $home->rules($layout['order']))->errors()
        ->has('layout.sections.videos--112233445566.items.0.source'))->toBeTrue();
});

it('previews unsaved theme options without changing the active storefront', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));

    $settings = StorefrontSetting::create([
        'id' => 1,
        'theme' => 'forklift',
        'options' => ['themes' => ['classic' => ['hero_title' => 'Tiêu đề đã lưu']]],
    ]);
    $url = '/storefront-theme-preview/classic';
    $payload = ['draft' => json_encode([
        'name' => 'Cửa hàng xem trước',
        'hero_title' => 'Tiêu đề chưa lưu',
        'hero_url' => 'https://example.test/draft-cover.webp',
        'product_placeholder' => ['mode' => 'custom', 'url' => 'https://example.test/draft-placeholder.webp'],
    ], JSON_THROW_ON_ERROR)];

    $this->post($url, $payload)->assertForbidden();

    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->post($url, $payload)->assertOk()
        ->assertSee('data-theme="classic"', false)
        ->assertSee('Cửa hàng xem trước')
        ->assertSee('Tiêu đề chưa lưu')
        ->assertSee('https://example.test/draft-cover.webp')
        ->assertDontSee('Tiêu đề đã lưu');

    expect($settings->refresh()->theme)->toBe('forklift')
        ->and($settings->options['themes']['classic']['hero_title'])->toBe('Tiêu đề đã lưu')
        ->and(app(Storefront::class)->theme)->toBe('forklift');
});

it('renders every storefront block as an independent instance and links to visible catalog and contact copies', function () {
    $home = new HomeLayout('forklift');
    $order = array_map(fn ($type) => $type.'--112233445566', array_keys($home->sections));
    $layout = [
        'order' => $order,
        'sections' => [
            'hero--112233445566' => ['text' => ['title' => 'Ảnh bìa bản sao'], 'background' => '#334455'],
            'services--112233445566' => ['text' => ['repair' => 'Bảo trì bản sao']],
            'news--112233445566' => ['text' => ['title' => 'Tin tức bản sao']],
            'help--112233445566' => ['text' => ['title' => 'Tư vấn bản sao']],
        ],
    ];

    expect(Validator::make(['layout' => $layout], $home->rules($order))->passes())->toBeTrue();
    StorefrontHomeLayout::create([
        'theme' => 'forklift',
        'revision' => (string) Str::uuid(),
        'layout' => $layout,
    ]);

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['Ảnh bìa bản sao', 'Bảo trì bản sao', 'Tư vấn bản sao', 'Tin tức bản sao'])
        ->assertSee('id="forklift-products"', false)
        ->assertSee('href="#parts--catalog--112233445566"', false)
        ->assertSee('href="#contact--contact--112233445566"', false)
        ->assertSee('href="/#service--services--112233445566"', false)
        ->assertSee('id="inquiry--contact--112233445566"', false)
        ->assertSee('id="stories--news--112233445566"', false)
        ->assertDontSee('id="parts"', false)
        ->assertDontSee('id="contact"', false);
});

it('links homepage catalog blocks to their category detail pages by default', function () {
    $category = Category::create(['name' => 'Động cơ xe nâng', 'slug' => 'dong-co']);
    StorefrontHomeLayout::create([
        'theme' => 'forklift',
        'revision' => (string) Str::uuid(),
        'layout' => [
            'order' => ['catalog'],
            'sections' => ['catalog' => ['items' => [
                ['source' => 'browse', 'title' => 'Tra cứu phụ tùng'],
                ['source' => 'category-'.$category->id, 'title' => $category->name],
            ]]],
        ],
    ]);

    $categoryUrl = route('categories.show', $category->slug);
    $this->get('/')->assertOk()
        ->assertSee('href="'.route('products.index').'" data-catalog-link', false)
        ->assertSee('data-catalog-group-urls="'.e(json_encode([$categoryUrl, null, null, null, null, null], JSON_THROW_ON_ERROR)).'"', false)
        ->assertSee('href="'.$categoryUrl.'" data-catalog-link', false);

    $this->get($categoryUrl)->assertOk()->assertSee($category->name);
});

it('publishes reordered catalog blocks with a selected category and supports deleting all of them', function () {
    Route::middleware('web')->group(base_path('routes/admin.php'));
    $category = Category::create(['name' => 'Bộ lọc xe nâng', 'slug' => 'bo-loc']);
    Product::create(['name' => 'Bộ lọc 02', 'slug' => 'bo-loc-02', 'category_id' => $category->id, 'is_published' => true]);
    $admin = User::factory()->create(['is_admin' => true]);
    $layout = [
        'order' => ['catalog'],
        'sections' => ['catalog' => ['items' => [
            ['source' => 'latest', 'title' => 'Vừa về kho'],
            ['source' => 'category-'.$category->id, 'title' => 'Bộ lọc đang bán', 'action' => 'Xem bộ lọc', 'url' => '/phu-tung?q=loc'],
        ]]],
    ];
    $payload = ['theme' => 'forklift', 'revision' => null, 'layout' => $layout];
    $this->actingAs($admin)->putJson('/live-edit-storefront', $payload)
        ->assertOk();
    $this->get('/')->assertOk()->assertSeeInOrder(['Vừa về kho', 'Bộ lọc đang bán', 'Xem bộ lọc', 'Bộ lọc 02'])
        ->assertSee('data-category-group="bo-loc"', false)
        ->assertSee('href="/phu-tung?q=loc" data-catalog-link', false)
        ->assertDontSee('data-catalog-browse', false);

    $payload['revision'] = StorefrontHomeLayout::findOrFail('forklift')->revision;
    $payload['layout']['sections']['catalog']['items'][1]['url'] = 'javascript:alert(1)';
    $this->putJson('/live-edit-storefront', $payload)->assertUnprocessable()
        ->assertJsonValidationErrors('layout.sections.catalog.items.1.url');

    $payload['layout']['sections']['catalog']['items'] = [];
    $this->putJson('/live-edit-storefront', $payload)->assertOk();
    $this->get('/')->assertOk()->assertDontSee('data-catalog-item', false);
});

it('renders single and responsive slideshow covers and respects a live editor override', function () {
    $settings = StorefrontSetting::create([
        'id' => 1,
        'theme' => 'forklift',
        'options' => ['themes' => [
            'forklift' => [
                'hero_mode' => 'slides',
                'hero_full_width' => true,
                'hero_slides' => [
                    ['desktop' => 'https://media.example.test/cover-a.webp', 'mobile' => 'https://media.example.test/cover-a-mobile.webp'],
                    ['desktop' => 'https://media.example.test/cover-b.webp'],
                ],
            ],
            'classic' => [
                'hero_mode' => 'single',
                'hero_full_width' => false,
                'hero_url' => 'https://media.example.test/classic.webp',
                'hero_mobile_url' => 'https://media.example.test/classic-mobile.webp',
            ],
        ]],
    ]);

    $this->get('/')->assertOk()->assertSee('store-hero-full')->assertSee('data-hero-controls', false)
        ->assertSee('media="(max-width: 767px)" srcset="https://media.example.test/cover-a-mobile.webp"', false)
        ->assertSeeInOrder(['cover-a.webp', 'cover-b.webp']);

    StorefrontHomeLayout::create([
        'theme' => 'forklift',
        'revision' => (string) Str::uuid(),
        'layout' => ['sections' => ['hero' => ['data' => [
            'image' => 'https://media.example.test/override.webp',
            'image-mobile-2' => 'https://media.example.test/slide-two-mobile.webp',
        ]]]],
    ]);
    $this->app->forgetScopedInstances();

    $this->get('/')->assertOk()->assertSee('override.webp')->assertSee('cover-b.webp')
        ->assertSee('srcset="https://media.example.test/slide-two-mobile.webp"', false)
        ->assertDontSee('cover-a.webp');

    $settings->update(['theme' => 'classic']);
    $this->app->forgetScopedInstances();

    $this->get('/')->assertOk()->assertSee('store-hero-contained')->assertSee('classic.webp')
        ->assertSee('classic-mobile.webp')->assertDontSee('data-hero-controls', false);
});
