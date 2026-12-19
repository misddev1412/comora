<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageStorefrontMenus;
use App\Filament\Pages\StorefrontAppearance;
use App\Filament\Pages\StorefrontContacts;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\ArticleResource\Pages\CreateArticle;
use App\Filament\Resources\ArticleResource\Pages\EditArticle;
use App\Filament\Resources\BrandResource;
use App\Filament\Resources\BrandResource\Pages\CreateBrand;
use App\Filament\Resources\BrandResource\Pages\EditBrand;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Media\MediaStorage;
use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\StorefrontHomeLayout;
use App\Models\StorefrontMenu;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Storefront\StorefrontMenus;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\AdminTestCase;

class ContentAdminTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_contact_settings_change_only_hotlines_and_detect_stale_saves(): void
    {
        $this->actingAs(User::factory()->create())->get(StorefrontContacts::getUrl())->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(StorefrontContacts::getUrl())->assertOk()->assertSeeInOrder([
            'Đầu trang', 'Sửa số đầu trang', 'Nội dung', 'Sửa số nội dung', 'Chân trang',
            'Sửa thông tin', 'Sửa số chân trang', 'Sửa bản đồ', 'Mở Google Maps',
        ])->assertSee('aria-label="Sửa bản đồ"', escape: false)->assertSee('x-tooltip=', escape: false);
        $record = StorefrontHomeLayout::create([
            'theme' => 'forklift', 'revision' => Str::uuid(), 'layout' => [
                'order' => ['hero'],
                'sections' => ['hero' => ['text' => ['title' => 'Tiêu đề giữ nguyên']], 'phones' => [
                    'data' => ['name-1' => 'Hotline cũ', 'number-1' => '0911 222 333'],
                ]],
                'dock' => ['side' => 'left'],
            ],
        ]);
        $stale = Livewire::test(StorefrontContacts::class)->mountAction('bodyPhones');
        $form = Livewire::test(StorefrontContacts::class);
        $legacyPhones = $form->instance()->data['phones'];
        $this->assertSame(['name' => 'Hotline cũ', 'number' => '0911 222 333'], $legacyPhones[0]);
        $form->assertSet('data.header', $legacyPhones)->assertSet('data.footer', $legacyPhones);
        $form->callAction('bodyPhones', ['entries' => [['name' => 'Kho', 'number' => '09------']]])
            ->assertHasActionErrors();
        $this->assertSame('0911 222 333', $record->fresh()->layout['sections']['phones']['data']['number-1']);
        $form->call('unmountAction');

        $phones = [['name' => 'Kho', 'number' => '+84 912 345 678'], ['name' => 'Kỹ thuật', 'number' => '0901 223 344']];
        $header = [['name' => 'Đầu trang', 'number' => '0901 111 111']];
        $footer = [['name' => 'Chân trang', 'number' => '0903 333 333']];
        $form->callAction('bodyPhones', ['entries' => $phones])->assertHasNoActionErrors()
            ->assertSet('data.header', $legacyPhones)->assertSet('data.footer', $legacyPhones);
        $form->callAction('headerPhones', ['entries' => $header])->assertHasNoActionErrors();
        $form->callAction('footerPhones', ['entries' => $footer])->assertHasNoActionErrors();
        $form->callAction('footerPhones', ['entries' => []])->assertHasNoActionErrors();
        $stale->fillForm(['entries' => [['name' => 'Bản cũ', 'number' => '0999 999 999']]])
            ->callMountedAction()->assertNotified('Thông tin đã được cập nhật ở nơi khác');
        $layout = $record->fresh()->layout;
        $this->assertSame($phones, $layout['sections']['phones']['items']);
        $this->assertSame($header, $layout['contact_phones']['header']);
        $this->assertSame([], $layout['contact_phones']['footer']);
        $this->assertSame(['hero'], $layout['order']);
        $this->assertSame('Tiêu đề giữ nguyên', $layout['sections']['hero']['text']['title']);
        $this->assertSame(['side' => 'left'], $layout['dock']);
    }

    public function test_admin_saves_footer_details_and_previews_valid_google_maps_urls(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $form = Livewire::test(StorefrontContacts::class);
        $phone = $form->instance()->data['footer'][0];

        $form->callAction('footerMap', [
            'map_url' => 'https://example.test/maps/office',
            'map_embed_url' => 'https://www.google.com/maps/search/?api=1',
        ])->assertHasActionErrors(['map_url', 'map_embed_url']);
        $this->assertDatabaseMissing('storefront_home_layouts', ['theme' => 'forklift']);
        $form->call('unmountAction');

        $form->callAction('footerDetails', [
            'company_name' => 'MGA QA',
            'address' => '55 Địa chỉ đăng ký mới',
            'office_address' => '37 Văn phòng mới',
            'email' => 'contact@example.test',
        ])->assertHasNoActionErrors();
        $form->callAction('footerMap', [
            'map_url' => 'https://maps.app.goo.gl/OfficeQA',
            'map_embed_url' => null,
        ])->assertHasNoActionErrors()
            ->assertSee('www.google.com/maps?q='.rawurlencode('37 Văn phòng mới'));
        $layout = StorefrontHomeLayout::findOrFail('forklift')->layout;
        $this->assertSame('37 Văn phòng mới', $layout['footer_details']['office_address']);
        $this->assertSame('https://maps.app.goo.gl/OfficeQA', $layout['footer_details']['map_url']);
        $this->assertNull($layout['footer_details']['map_embed_url']);
        $this->assertSame($phone, $form->instance()->data['footer'][0]);

        $form->callAction('footerMap', ['show_map' => false])->assertHasNoActionErrors()
            ->assertSee('Bản đồ đang tắt.')->assertDontSee('Mở Google Maps');
    }

    public function test_menu_deep_link_opens_the_requested_theme_and_location(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::withQueryParams(['theme' => 'classic', 'location' => 'footer'])
            ->test(ManageStorefrontMenus::class)
            ->assertSet('theme', 'classic')
            ->assertSet('location', 'footer')
            ->assertSee('location-classic-footer', escape: false);
    }

    public function test_category_deep_link_restores_search_and_pagination(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        foreach (range(1, 12) as $index) {
            Category::create(['name' => "Gốc kiểm thử {$index}", 'slug' => "deeplink-root-{$index}"]);
        }

        $this->get(CategoryResource::getUrl('index', ['search' => 'Gốc kiểm thử', 'perPage' => 10, 'page' => 2]))
            ->assertOk()
            ->assertSee('Trang 2 / 2')
            ->assertSee('Gốc kiểm thử 12');
    }

    public function test_menu_quick_links_follow_slugs_and_only_show_published_targets(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Danh mục menu', 'slug' => 'danh-muc-menu']);
        $product = Product::create([
            'name' => 'Sản phẩm menu', 'slug' => 'san-pham-menu', 'category_id' => $category->id, 'is_published' => true,
        ]);
        $article = Article::create([
            'title' => 'Bài viết menu', 'slug' => 'bai-viet-menu', 'body' => '<p>Nội dung</p>', 'published_at' => now()->subMinute(),
        ]);

        StorefrontMenu::create(['theme' => 'classic', 'items' => ['header' => []]]);
        $editor = Livewire::test(ManageStorefrontMenus::class)->set('theme', 'classic');
        foreach ([
            ['label' => 'Sản phẩm', 'link_type' => 'product', 'target_id' => $product->id],
            ['label' => 'Danh mục', 'link_type' => 'category', 'target_id' => $category->id],
            ['label' => 'Tin tức', 'link_type' => 'article', 'target_id' => $article->id],
            ['label' => 'Website', 'link_type' => 'external', 'url' => 'https://example.com/about'],
            ['label' => 'Liên hệ', 'link_type' => 'custom', 'url' => '/lien-he'],
        ] as $item) {
            $editor->mountAction(TestAction::make('menuItem')->arguments(['location' => 'header']))
                ->fillForm($item)->callMountedAction()->assertHasNoFormErrors();
        }
        $editor->call('save')->assertHasNoErrors();

        $product->update(['slug' => 'san-pham-menu-moi']);
        $article->update(['published_at' => null]);
        $this->assertSame([
            '/san-pham/san-pham-menu-moi',
            '/danh-muc/danh-muc-menu',
            'https://example.com/about',
            '/lien-he',
        ], array_column(StorefrontMenus::linksForTheme('classic')['header'], 'url'));
    }

    public function test_sidebar_quick_edit_changes_a_nested_menu_item_without_changing_its_category(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Lọc dầu', 'slug' => 'loc-dau-sidebar']);
        $child = ['label' => 'Lọc dầu', 'link_type' => 'category', 'target_id' => $category->id];
        $menu = StorefrontMenu::create(['theme' => 'forklift', 'items' => [
            'sidebar' => [['label' => 'Phụ tùng', 'url' => '/phu-tung', 'children' => [$child]]],
        ]]);
        $edit = TestAction::make('editSidebarItem')->arguments([
            'item' => StorefrontMenus::linksForTheme('forklift', editor: true)['header'][0]['children'][0]['children'][0]['editor_key'],
        ]);

        Livewire::test(ManageStorefrontMenus::class)->mountAction($edit)
            ->assertSet('mountedActions.0.data.label', 'Lọc dầu')
            ->fillForm(['label' => 'Danh sách lọc dầu', 'link_type' => 'external', 'url' => 'https://example.com/loc-dau', 'icon' => 'link'])
            ->callMountedAction()->assertHasNoFormErrors();

        $items = $menu->fresh()->items;
        $this->assertArrayNotHasKey('sidebar', $items);
        $directory = $items['header'][0];
        $this->assertSame('Phụ tùng', $directory['children'][0]['label']);
        $this->assertEquals([
            'label' => 'Danh sách lọc dầu', 'link_type' => 'external', 'url' => 'https://example.com/loc-dau', 'icon' => 'link',
        ], $directory['children'][0]['children'][0]);
        $this->assertSame('Lọc dầu', $category->fresh()->name);
    }

    public function test_directory_menu_is_saved_under_the_header_and_rendered_in_the_storefront_preview(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Danh mục mẫu', 'slug' => 'danh-muc-mau']);
        $menu = StorefrontMenu::create(['theme' => 'forklift', 'items' => [
            'sidebar' => [
                ['label' => 'Mục A', 'link_type' => 'category', 'target_id' => $category->id],
                ['label' => 'Mục B', 'url' => '/phu-tung'],
            ],
            'header' => [['label' => 'Bài viết', 'url' => '/tin-tuc', 'icon' => 'document']],
            'footer' => [['label' => 'Hỗ trợ', 'url' => '/#contact', 'icon' => 'phone']],
        ]]);

        $editor = Livewire::test(ManageStorefrontMenus::class)->set('theme', 'forklift');
        $directory = $editor->get('draft.directory.children');
        $this->assertSame(['Mục A', 'Mục B'], array_column($directory, 'label'));
        [$a, $b] = array_keys($directory);
        $editor->call('moveItem', $b, $a, 'before')
            ->mountAction(TestAction::make('menuItem')->arguments(['location' => 'directory', 'id' => $b]))
            ->fillForm(['label' => 'Mục B', 'link_type' => 'external', 'url' => 'https://example.com/parts'])
            ->callMountedAction()->assertHasNoFormErrors();
        $editor->mountAction(TestAction::make('menuItem')->arguments(['location' => 'directory', 'parent' => $b]))
            ->fillForm(['label' => 'Liên kết con', 'link_type' => 'custom', 'url' => '/lien-ket-con', 'icon' => 'pin'])
            ->callMountedAction()->assertHasNoFormErrors();
        $editor->mountAction(TestAction::make('directorySettings'))
            ->fillForm(['label' => 'Danh mục phụ tùng', 'placement' => 'both', 'icon' => 'grid'])
            ->callMountedAction()->assertHasNoFormErrors();
        $editor->call('save')->assertHasNoErrors()->call('save')->assertHasNoErrors();

        $items = $menu->fresh()->items;
        $this->assertArrayNotHasKey('sidebar', $items);
        $this->assertSame(StorefrontMenus::DIRECTORY, $items['header'][0]['kind']);
        $this->assertSame('Bài viết', $items['header'][1]['label']);
        $this->assertSame('both', $items['header'][0]['placement']);
        $this->assertSame('grid', $items['header'][0]['icon']);
        $this->assertSame('sidebar', StorefrontMenus::linksForTheme('classic')['directory']['placement']);
        $category->update(['slug' => 'danh-muc-cap-nhat']);

        $this->get(route('admin.storefront-live.preview'))->assertOk()
            ->assertSeeInOrder(['data-directory', 'Danh mục phụ tùng', 'Mục B', 'Liên kết con', 'Mục A'], false)
            ->assertSee('href="https://example.com/parts"', false)
            ->assertSee('href="/danh-muc/danh-muc-cap-nhat"', false)
            ->assertSee('data-menu-icon="grid"', false)
            ->assertSee('data-menu-icon="pin"', false)
            ->assertSee('data-menu-icon="document"', false)
            ->assertSee('data-menu-icon="phone"', false)
            ->assertSee('class="directory-sidebar"', false);
    }

    public function test_directory_reparenting_validates_depth_and_rejects_a_stale_save(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $menu = StorefrontMenu::create(['theme' => 'forklift', 'items' => ['sidebar' => [
            ['label' => 'Nhóm', 'url' => '/phu-tung', 'children' => [['label' => 'Mục con', 'url' => '/tin-tuc']]],
            ['label' => 'Đích', 'url' => '/'],
        ]]]);

        $editor = Livewire::test(ManageStorefrontMenus::class)->set('theme', 'forklift');
        $items = $editor->get('draft.directory.children');
        [$group, $target] = array_keys($items);
        $child = array_key_first($items[$group]['children']);
        $editor->call('moveItem', $group, $target, 'inside')->assertHasErrors('menu');
        $editor->call('moveItem', $child, $target, 'inside')->assertHasNoErrors();
        $this->assertSame('Mục con', $editor->get("draft.directory.children.{$target}.children.{$child}.label"));

        $menu->update(['items' => ['header' => [['label' => 'Đã lưu từ phiên khác', 'url' => '/']]]]);
        $editor->call('save')->assertHasErrors('menu');
        $this->assertSame('Đã lưu từ phiên khác', $menu->fresh()->items['header'][0]['label']);
    }

    public function test_changing_the_directory_placement_keeps_automatic_categories_in_sync(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageStorefrontMenus::class)->set('theme', 'classic')
            ->mountAction(TestAction::make('directorySettings'))
            ->fillForm(['label' => 'Danh mục Classic', 'placement' => 'dropdown'])
            ->callMountedAction()->assertHasNoFormErrors()
            ->call('save')->assertHasNoErrors();

        Category::create(['name' => 'Danh mục thêm sau', 'slug' => 'danh-muc-them-sau']);
        $directory = StorefrontMenus::linksForTheme('classic')['directory'];
        $this->assertSame('dropdown', $directory['placement']);
        $this->assertContains('/danh-muc/danh-muc-them-sau', array_column($directory['children'], 'url'));
        $this->assertArrayNotHasKey('children', StorefrontMenu::findOrFail('classic')->items['directory']);
    }

    public function test_article_can_be_previewed_before_saving_and_keeps_its_url_when_renamed(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(ArticleResource::getUrl('create'))->assertOk();

        $create = Livewire::test(CreateArticle::class)
            ->set('data.title', 'Hướng dẫn thay lọc')
            ->assertSet('data.slug', 'huong-dan-thay-loc')
            ->fillForm(['body' => '<p>Nội dung chưa lưu</p>'])
            ->mountAction(TestAction::make('previewArticle')->schemaComponent('form-actions', 'content'));

        $this->assertStringContainsString('Nội dung chưa lưu', $create->effects['partials']['action-modals']);
        $this->assertDatabaseMissing('articles', ['slug' => 'huong-dan-thay-loc']);

        $create->unmountAction()->call('create')->assertHasNoFormErrors();
        $article = Article::where('slug', 'huong-dan-thay-loc')->sole();
        $this->assertSame('Bản nháp', $article->publicationStatus());

        Livewire::test(EditArticle::class, ['record' => $article->id])
            ->set('data.title', 'Đổi tiêu đề')
            ->assertSet('data.slug', 'huong-dan-thay-loc')
            ->call('save')->assertHasNoFormErrors();

        $article->update(['published_at' => now()->addDay()]);
        $this->assertSame('Đã lên lịch', $article->publicationStatus());
        $this->assertFalse(Article::published()->whereKey($article)->exists());
        $this->travel(2)->days();
        $this->assertTrue(Article::published()->whereKey($article)->exists());
    }

    public function test_brand_pages_can_select_and_upload_a_logo_through_the_media_library(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        config([
            'filesystems.disks.s3.key' => 'test',
            'filesystems.disks.s3.secret' => 'test',
            'filesystems.disks.s3.bucket' => 'test',
            'filesystems.disks.s3.endpoint' => 'https://s3.example.test',
            'filesystems.disks.s3.url' => 'https://media.example.test',
        ]);

        $logo = $admin->mediaFiles()->create([
            'object_key' => 'images/brands/existing.webp', 'original_name' => 'existing.webp',
            'mime_type' => 'image/webp', 'size' => 42, 'is_public' => true,
        ]);
        $this->get(BrandResource::getUrl())->assertOk()->assertSee(BrandResource::getUrl('create'));
        $this->get(BrandResource::getUrl('create'))->assertOk()->assertSee('Chọn hoặc tải logo');

        $picker = TestAction::make('selectUploadedImage')->schemaComponent('logo_url');
        Livewire::test(CreateBrand::class)
            ->fillForm(['name' => 'Đối tác kiểm thử logo', 'website' => 'https://brand.example.test', 'is_partner' => true])
            ->callAction($picker, ['source' => 'library', 'image_id' => $logo->id])
            ->assertSet('data.logo_url', $logo->publicUrl())
            ->call('create')->assertHasNoFormErrors();

        $brand = Brand::where('name', 'Đối tác kiểm thử logo')->sole();
        $this->assertSame($logo->publicUrl(), $brand->logo_url);
        $this->get(BrandResource::getUrl('edit', ['record' => $brand]))->assertOk()->assertSee('Chọn hoặc tải logo');

        $storage = $this->createMock(MediaStorage::class);
        $storage->expects($this->once())->method('store')->willReturnCallback(
            function (UploadedFile $upload, User $owner, string $directory) use ($admin): MediaFile {
                $this->assertTrue($owner->is($admin));
                $this->assertSame('brands', $directory);

                return $owner->mediaFiles()->create([
                    'object_key' => 'images/brands/new.gif', 'original_name' => $upload->getClientOriginalName(),
                    'mime_type' => 'image/gif', 'size' => $upload->getSize(), 'is_public' => true,
                ]);
            },
        );
        $this->instance(MediaStorage::class, $storage);
        $gif = base64_decode('R0lGODlhAQABAPAAAAAAAAAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==');

        Livewire::test(EditBrand::class, ['record' => $brand->id])
            ->mountAction($picker)
            ->set('mountedActions.0.data.source', 'upload')
            ->set('mountedActions.0.data.file', UploadedFile::fake()->createWithContent('new.gif', $gif))
            ->callMountedAction()->assertHasNoFormErrors()
            ->call('save')->assertHasNoFormErrors();

        $uploaded = $admin->mediaFiles()->where('original_name', 'new.gif')->sole();
        $this->assertSame($uploaded->publicUrl(), $brand->fresh()->logo_url);
        $this->assertDatabaseHas('brands', ['id' => $brand->id, 'is_partner' => true, 'website' => 'https://brand.example.test']);
    }

    public function test_storefront_appearance_saves_responsive_cover_slides_and_remembers_single_images(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Livewire::withQueryParams(['theme' => 'forklift'])->test(StorefrontAppearance::class)
            ->assertSee('Kiểu ảnh bìa')
            ->assertSee('1920 × 800 px')
            ->assertSee('1080 × 1350 px')
            ->fillForm([
                'hero_url' => 'https://media.example.test/single.webp',
                'hero_mobile_url' => 'https://media.example.test/single-mobile.webp',
            ])->call('save')->assertHasNoFormErrors();

        Livewire::withQueryParams(['theme' => 'forklift'])->test(StorefrontAppearance::class)
            ->set('data.hero_mode', 'slides')
            ->fillForm([
                'hero_full_width' => true,
                'hero_slides' => [
                    ['desktop' => 'https://media.example.test/one.webp', 'mobile' => 'https://media.example.test/one-mobile.webp'],
                    ['desktop' => 'https://media.example.test/two.webp'],
                ],
            ])->call('save')->assertHasNoFormErrors();

        $theme = StorefrontSetting::findOrFail(1)->options['themes']['forklift'];
        $this->assertTrue($theme['hero_full_width']);
        $this->assertSame('slides', $theme['hero_mode']);
        $this->assertSame('https://media.example.test/one-mobile.webp', $theme['hero_slides'][0]['mobile']);
        $this->assertSame('https://media.example.test/single.webp', $theme['hero_url']);
    }

    public function test_category_slug_is_generated_on_create_and_preserved_on_rename(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $existing = Category::create(['name' => 'Lọc dầu', 'slug' => 'loc-dau']);

        Livewire::test(CreateCategory::class)
            ->set('data.name', 'Lọc dầu')
            ->assertSet('data.slug', 'loc-dau-2')
            ->set('data.name', 'Lọc dầu thủy lực')
            ->assertSet('data.slug', 'loc-dau-thuy-luc')
            ->set('data.slug', 'loc-dau-tuy-chinh')
            ->set('data.name', 'Lọc dầu xe nâng')
            ->assertSet('data.slug', 'loc-dau-tuy-chinh')
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('categories', ['name' => 'Lọc dầu xe nâng', 'slug' => 'loc-dau-tuy-chinh']);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Lọc dầu'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('categories', ['name' => 'Lọc dầu', 'slug' => 'loc-dau-2']);

        Livewire::test(EditCategory::class, ['record' => $existing->id])
            ->set('data.name', 'Lọc dầu mới')
            ->assertSet('data.slug', 'loc-dau')
            ->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('categories', ['id' => $existing->id, 'name' => 'Lọc dầu mới', 'slug' => 'loc-dau']);
    }

    public function test_category_visuals_are_saved_and_used_by_linked_menu_items(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        config([
            'filesystems.disks.s3.key' => 'test',
            'filesystems.disks.s3.secret' => 'test',
            'filesystems.disks.s3.bucket' => 'test',
            'filesystems.disks.s3.endpoint' => 'https://s3.example.test',
            'filesystems.disks.s3.url' => 'https://media.example.test',
        ]);
        $storage = $this->createMock(MediaStorage::class);
        $storage->expects($this->once())->method('store')->willReturnCallback(
            function (UploadedFile $upload, User $owner, string $directory) use ($admin): MediaFile {
                $this->assertTrue($owner->is($admin));
                $this->assertSame('categories', $directory);

                return $owner->mediaFiles()->create([
                    'object_key' => 'images/categories/category.gif',
                    'original_name' => $upload->getClientOriginalName(),
                    'mime_type' => 'image/gif',
                    'size' => $upload->getSize(),
                    'is_public' => true,
                ]);
            },
        );
        $this->instance(MediaStorage::class, $storage);
        $category = Category::create(['name' => 'Phụ tùng thủy lực', 'slug' => 'phu-tung-thuy-luc']);
        $gif = base64_decode('R0lGODlhAQABAPAAAAAAAAAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==');

        Livewire::test(EditCategory::class, ['record' => $category->id])
            ->callAction(TestAction::make('chooseMenuIcon')->schemaComponent('icon'), ['choice' => 'tool'])
            ->assertSet('data.icon', 'tool')
            ->mountAction(TestAction::make('selectUploadedImage')->schemaComponent('image_url'))
            ->set('mountedActions.0.data.source', 'upload')
            ->set('mountedActions.0.data.file', UploadedFile::fake()->createWithContent('category.gif', $gif))
            ->callMountedAction()->assertHasNoFormErrors()
            ->call('save')->assertHasNoFormErrors();

        $media = $admin->mediaFiles()->where('original_name', 'category.gif')->sole();
        $this->assertStringStartsWith('images/categories/', $media->object_key);
        $this->assertSame($media->publicUrl(), $category->refresh()->image_url);
        $this->assertSame('tool', $category->icon);
        $this->get(route('admin.storefront-live.preview'))->assertOk()
            ->assertSee('src="'.$media->publicUrl().'"', false);

        $link = ['label' => $category->name, 'link_type' => 'category', 'target_id' => $category->id];
        StorefrontMenu::create(['theme' => 'classic', 'items' => [
            'directory' => ['children' => [$link, ['icon' => 'none'] + $link]],
        ]]);

        $children = StorefrontMenus::linksForTheme('classic')['directory']['children'];
        $this->assertSame($media->publicUrl(), $children[0]['image_url']);
        $this->assertSame('none', $children[1]['icon']);
        $this->assertArrayNotHasKey('image_url', $children[1]);

        $category->update(['image_url' => null]);
        $this->assertSame('tool', StorefrontMenus::linksForTheme('classic')['directory']['children'][0]['icon']);
    }

    public function test_category_quick_edit_updates_the_row_without_changing_the_slug_implicitly(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $root = Category::create(['name' => 'Nhóm sửa nhanh', 'slug' => 'nhom-sua-nhanh']);
        $child = Category::create(['name' => 'Mục sửa nhanh', 'slug' => 'muc-sua-nhanh', 'parent_id' => $root->id]);

        $tree = Livewire::test(ManageCategories::class)
            ->assertSee('Nhóm cha')->assertSee('0 sản phẩm')->assertSee('1 danh mục con')
            ->assertSee('aria-label="Chỉnh sửa Nhóm sửa nhanh"', escape: false)
            ->assertSee('Chỉnh sửa danh mục')
            ->call('toggleCategory', $root->id)
            ->assertSee('Danh mục con');
        $quickEdit = TestAction::make('quickEditCategory')->arguments(['id' => $child->id]);

        $tree->mountAction($quickEdit);
        $tree->assertSet('mountedActions.0.data.name', $child->name)->assertSet('mountedActions.0.data.slug', $child->slug)
            ->fillForm(['slug' => $root->slug])
            ->callMountedAction()->assertHasFormErrors(['slug' => 'unique'])
            ->fillForm(['name' => 'Mục đã sửa nhanh', 'slug' => $child->slug, 'show_on_home' => true, 'show_in_sidebar' => false])
            ->callMountedAction()->assertHasNoFormErrors()
            ->assertSee('Mục đã sửa nhanh');

        $this->assertDatabaseHas('categories', [
            'id' => $child->id, 'name' => 'Mục đã sửa nhanh', 'slug' => 'muc-sua-nhanh', 'parent_id' => $root->id,
            'show_on_home' => true, 'show_in_sidebar' => false,
        ]);
    }

    public function test_category_pages_count_only_roots_and_moves_work_across_pages(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $roots = collect(range(1, 12))->map(fn (int $i) => Category::create([
            'name' => "Gốc kiểm thử {$i}", 'slug' => "cat-root-{$i}",
        ]));
        $child = Category::create(['name' => 'Danh mục con kiểm thử', 'slug' => 'cat-child', 'parent_id' => $roots[0]->id]);
        $this->get(CategoryResource::getUrl())->assertOk()
            ->assertSee('Danh mục gốc có 1 danh mục con')
            ->assertDontSee('Danh mục con kiểm thử');

        $tree = Livewire::test(ManageCategories::class)
            ->set('perPage', 10)
            ->assertSee('12 danh mục gốc')
            ->assertSee('Mở danh mục con của Gốc kiểm thử 1')
            ->assertDontSee('Danh mục con kiểm thử')
            ->assertDontSee('Gốc kiểm thử 11')
            ->call('toggleCategory', $roots[0]->id)
            ->assertSee('Danh mục con kiểm thử')
            ->assertSee('Danh mục con của Gốc kiểm thử 1')
            ->assertSee('Thu gọn Gốc kiểm thử 1')
            ->call('toggleCategory', $roots[0]->id)
            ->assertDontSee('Danh mục con kiểm thử')
            ->call('gotoPage', 2)
            ->assertSee('Gốc kiểm thử 11')
            ->assertDontSee('Danh mục con kiểm thử');

        $tree->callAction(TestAction::make('moveCategoryTo')->arguments(['id' => $roots[11]->id]), [
            'position' => 'before', 'target' => $roots[0]->id,
        ])->assertHasNoFormErrors();
        $this->assertSame($roots[11]->id, Category::whereNull('parent_id')->inTreeOrder()->first()->id);

        $tree->call('moveCategory', $child->id, $roots[10]->id, 'inside');
        $this->assertSame($roots[10]->id, $child->fresh()->parent_id);
        $tree->set('search', 'Danh mục con kiểm thử')
            ->assertSee('Gốc kiểm thử 11')
            ->assertDontSee('<strong>Danh mục con kiểm thử</strong>', false)
            ->call('toggleCategory', $roots[10]->id)
            ->assertSee('Danh mục con kiểm thử')
            ->set('search', '');
        $tree->call('moveCategory', $roots[10]->id, $roots[0]->id, 'inside')->assertHasErrors('tree');
        $this->assertNull($roots[10]->fresh()->parent_id);

        $tree->call('moveCategory', $child->id, null, 'root');
        $this->assertNull($child->fresh()->parent_id);
        $this->assertSame($child->id, Category::whereNull('parent_id')->inTreeOrder()->get()->last()->id);
    }
}
