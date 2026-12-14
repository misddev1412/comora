<?php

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
    $this->get('/storefront-theme-preview/classic')->assertNotFound();
    $this->putJson('/live-edit-storefront')->assertNotFound();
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
