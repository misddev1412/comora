<?php

namespace Tests\Feature;

use App\Filament\Resources\ForkliftModelResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Filament\Support\TableDefaults;
use App\Livewire\MediaImageGrid;
use App\Media\MediaStorage;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\AdminTestCase;

class ProductAdminTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_product_list_shows_and_sorts_by_posted_date_in_vietnam_time(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Danh mục ngày đăng', 'slug' => 'danh-muc-ngay-dang']);
        $newer = Product::create(['category_id' => $category->id, 'name' => 'Ngày đăng mới', 'slug' => 'ngay-dang-moi', 'created_at' => '2026-03-02 20:30:00']);
        $older = Product::create(['category_id' => $category->id, 'name' => 'Ngày đăng cũ', 'slug' => 'ngay-dang-cu', 'created_at' => '2026-03-01 02:00:00']);

        Livewire::test(ManageProducts::class)
            ->searchTable('Ngày đăng')
            ->assertTableColumnVisible('created_at')
            ->assertTableColumnFormattedStateSet('created_at', Carbon::parse('2026-03-03 03:30:00')->format(TableDefaults::DATE_TIME_FORMAT), $newer)
            ->sortTable('created_at')
            ->assertCanSeeTableRecords([$older, $newer], inOrder: true)
            ->sortTable('created_at', 'desc')
            ->assertCanSeeTableRecords([$newer, $older], inOrder: true);
    }

    public function test_product_deep_links_restore_the_form_tab_and_table_page_size(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Danh mục deeplink', 'slug' => 'deeplink-products']);
        $product = Product::create(['name' => 'Sản phẩm deeplink', 'slug' => 'deeplink-product', 'category_id' => $category->id, 'stock_quantity' => 5]);

        $this->get(ProductResource::getUrl())->assertOk()
            ->assertSee('fi-ac-icon-btn-action', escape: false)
            ->assertSee('aria-label="Điều chỉnh tồn kho"', escape: false)
            ->assertSee('aria-label="Sửa nhanh"', escape: false);

        Livewire::test(ManageProducts::class)
            ->callAction(TestAction::make('quickEdit')->table($product), ['name' => 'Tên đã sửa nhanh', 'sku' => 'QUICK-EDIT', 'price_vnd' => 20000])
            ->assertHasNoActionErrors();
        $product->refresh();
        $this->assertSame('Tên đã sửa nhanh', $product->name);
        $this->assertSame('QUICK-EDIT', $product->sku);
        $this->assertSame(20000, $product->price_vnd);
        $this->assertSame(5, $product->stock_quantity);

        $this->get(ProductResource::getUrl('create', ['tab' => 'media']))
            ->assertOk()
            ->assertSee('activeTab: 3', escape: false);

        $this->get(ProductResource::getUrl('edit', ['record' => $product, 'tab' => 'pricing-variants']))
            ->assertOk()
            ->assertSee('activeTab: 2', escape: false);

        Livewire::withQueryParams(['perPage' => 25, 'page' => 2])
            ->test(ManageProducts::class)
            ->assertSet('tableRecordsPerPage', 25)
            ->assertSet('paginators.page', 2);

        Livewire::withQueryParams(['perPage' => 1000000])
            ->test(ManageProducts::class)
            ->assertSet('tableRecordsPerPage', 10);
    }

    public function test_product_slug_is_generated_and_remains_editable(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Phụ tùng', 'slug' => 'phu-tung-slug-test']);
        $first = Product::create([
            'category_id' => $category->id,
            'name' => 'Đệm cao su',
            'slug' => 'dem-cao-su',
        ]);

        Livewire::test(CreateProduct::class)
            ->set('data.name', 'Đệm cao su')
            ->assertSet('data.slug', 'dem-cao-su-2')
            ->set('data.name', 'Đệm cao su lớn')
            ->assertSet('data.slug', 'dem-cao-su-lon')
            ->set('data.slug', 'duong-dan-rieng')
            ->set('data.name', 'Đệm cao su nhỏ')
            ->assertSet('data.slug', 'duong-dan-rieng')
            ->set('data.category_id', $category->id)
            ->call('create')->assertHasNoFormErrors();

        $this->assertDatabaseHas('products', ['name' => 'Đệm cao su nhỏ', 'slug' => 'duong-dan-rieng']);

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Đệm cao su', 'category_id' => $category->id])
            ->call('create')->assertHasNoFormErrors();

        $this->assertDatabaseHas('products', ['name' => 'Đệm cao su', 'slug' => 'dem-cao-su-2']);

        Livewire::test(EditProduct::class, ['record' => $first->id])
            ->set('data.name', 'Đệm mới')
            ->assertSet('data.slug', 'dem-cao-su')
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('dem-cao-su', $first->fresh()->slug);
    }

    public function test_product_variants_can_be_enabled_edited_and_disabled_without_losing_them(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Bánh xe', 'slug' => 'banh-xe-variant-test']);

        $create = Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Bánh xe PU', 'category_id' => $category->id, 'variants_enabled' => true])
            ->call('create')->assertHasFormErrors(['variants']);

        $create->fillForm([
            'variants' => [
                ['name' => '80 mm', 'sku' => 'PU-80', 'price_vnd' => 200000, 'stock_quantity' => 5],
                ['name' => '100 mm', 'sku' => 'PU-100', 'price_vnd' => 250000, 'stock_quantity' => 3],
            ],
        ])->call('create')->assertHasNoFormErrors();

        $product = Product::where('slug', 'banh-xe-pu')->sole();
        $this->assertTrue($product->variants_enabled);
        $this->assertSame(['PU-80', 'PU-100'], $product->variants()->orderBy('sort_order')->pluck('sku')->all());
        $first = $product->variants()->where('sku', 'PU-80')->sole();

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->set('data.variants.record-'.$first->id.'.stock_quantity', 9)
            ->set('data.stock_reason', 'Kiểm kê lại bánh xe 80 mm')
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(9, $first->fresh()->stock_quantity);

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->set('data.variants_enabled', false)
            ->call('save')->assertHasNoFormErrors();

        $this->assertFalse($product->fresh()->variants_enabled);
        $this->assertSame(2, $product->variants()->count());

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->set('data.variants_enabled', true)
            ->assertSet('data.variants.record-'.$first->id.'.stock_quantity', 9)
            ->call('save')->assertHasNoFormErrors();

        $this->assertTrue($product->fresh()->variants_enabled);
        $this->assertSame(2, $product->variants()->count());
    }

    public function test_variant_matrix_generates_combinations_and_retains_existing_variant_ids(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Bánh xe', 'slug' => 'banh-xe-matrix']);
        $product = Product::create([
            'name' => 'Bánh xe PU', 'slug' => 'banh-xe-matrix', 'category_id' => $category->id,
            'price_vnd' => 90000, 'stock_quantity' => 15,
        ]);
        $generate = TestAction::make('generateVariantMatrix')->schemaComponent('productVariantActions');
        $bulk = TestAction::make('bulkVariantPrices')->schemaComponent('productVariantActions');
        $axes = [
            ['name' => 'Kích thước', 'values' => ['80 mm', '100 mm']],
            ['name' => 'Màu', 'values' => ['Đỏ', 'Xanh']],
        ];

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->set('data.variants_enabled', true)
            ->set('data.variant_axes', $axes)
            ->set('data.price_vnd', 12)
            ->set('data.stock_quantity', 2)
            ->callAction($generate)
            ->callAction($bulk, ['price_vnd' => 120000])
            ->call('save')->assertHasNoFormErrors();

        $rows = $product->variants()->orderBy('sort_order')->get();
        $this->assertSame(['80 mm / Đỏ', '80 mm / Xanh', '100 mm / Đỏ', '100 mm / Xanh'], $rows->pluck('name')->all());
        $this->assertSame([120000, 120000, 120000, 120000], $rows->pluck('price_vnd')->all());
        $this->assertEquals(['Kích thước' => '80 mm', 'Màu' => 'Đỏ'], $rows[0]->option_values);
        $this->assertSame(90000, $product->fresh()->price_vnd);
        $this->assertSame(15, $product->fresh()->stock_quantity);

        $axes[0]['values'] = ['80 mm', '125 mm'];
        $quickEdit = TestAction::make('quickEditVariant')->schemaComponent('variants')->arguments(['item' => 'record-'.$rows[0]->id]);
        $edit = Livewire::test(EditProduct::class, ['record' => $product->id])
            ->callAction($quickEdit, ['sku' => 'PU-80-DO', 'price_vnd' => 125000, 'stock_quantity' => 8])
            ->assertHasNoActionErrors();
        $this->assertNull($rows[0]->fresh()->stock_quantity);
        $edit->call('save')->assertHasFormErrors(['stock_reason'])
            ->set('data.stock_reason', 'Kiểm kê lại biến thể màu đỏ')
            ->set('data.variant_axes', $axes)
            ->call('save')->assertHasFormErrors(['variants'])
            ->callAction($generate)
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(4, $product->variants()->count());
        $this->assertSame(125000, $rows[0]->fresh()->price_vnd);
        $this->assertSame(8, $rows[0]->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_adjustments', [
            'product_id' => $product->id, 'variant_id' => $rows[0]->id, 'quantity_before' => null,
            'quantity_after' => 8, 'sku' => 'PU-80-DO', 'reason' => 'Kiểm kê lại biến thể màu đỏ',
        ]);
        $this->assertNull($rows[2]->fresh());
        $this->assertNull($product->variants()->where('name', '125 mm / Đỏ')->sole()->stock_quantity);
    }

    public function test_bulk_variant_stock_can_set_zero_and_clear_quantities(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Bánh xe', 'slug' => 'banh-xe-ton-kho']);
        $product = Product::create([
            'name' => 'Bánh xe có biến thể', 'slug' => 'banh-xe-co-bien-the', 'category_id' => $category->id,
            'variants_enabled' => true, 'stock_quantity' => 987654,
        ]);
        $first = $product->variants()->create(['name' => '80 mm', 'stock_quantity' => 5]);
        $second = $product->variants()->create(['name' => '100 mm', 'stock_quantity' => null]);
        $product->variants()->create(['name' => '125 mm', 'stock_quantity' => 0]);
        $single = Product::create([
            'name' => 'Bánh xe bán lẻ', 'slug' => 'banh-xe-ban-le', 'category_id' => $category->id, 'stock_quantity' => 9,
        ]);
        $bulk = TestAction::make('bulkVariantStock')->schemaComponent('productVariantActions');

        $this->get(ProductResource::getUrl())->assertOk()
            ->assertSee('Còn 5')
            ->assertSee('1 còn hàng · 1 hết hàng · 1 chưa cập nhật')
            ->assertDontSee('987654')->assertDontSee('987.654');
        Livewire::test(ManageProducts::class)
            ->sortTable('stock_quantity', 'asc')
            ->assertCanSeeTableRecords([$product, $single], inOrder: true);

        $edit = Livewire::test(EditProduct::class, ['record' => $product->id])
            ->callAction($bulk, ['stock_quantity' => 0])
            ->assertHasNoFormErrors();
        $this->assertSame(5, $first->fresh()->stock_quantity);
        $this->assertNull($second->fresh()->stock_quantity);

        $edit->set('data.stock_reason', 'Không còn hàng sau kiểm kê')->call('save')->assertHasNoFormErrors();
        $this->assertSame([0, 0, 0], $product->variants()->orderBy('id')->pluck('stock_quantity')->all());

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->callAction($bulk, ['unconfirmed' => true])
            ->set('data.stock_reason', 'Chờ kiểm kê lại')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame([null, null, null], $product->variants()->orderBy('id')->pluck('stock_quantity')->all());
        $this->assertSame(987654, $product->fresh()->stock_quantity);
        $this->assertSame(5, StockAdjustment::where('product_id', $product->id)->count());
        $this->assertDatabaseHas('stock_adjustments', [
            'variant_id' => $first->id, 'quantity_before' => 5, 'quantity_after' => 0, 'reason' => 'Không còn hàng sau kiểm kê',
        ]);
        $this->assertDatabaseHas('stock_adjustments', [
            'variant_id' => $second->id, 'quantity_before' => 0, 'quantity_after' => null, 'reason' => 'Chờ kiểm kê lại',
        ]);
    }

    public function test_products_can_manage_compatibility_and_multi_media_from_the_form(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create(['is_admin' => true]);
        $category = Category::create(['name' => 'Danh mục sản phẩm thử', 'slug' => 'danh-muc-san-pham-thu']);
        $brand = Brand::create(['name' => 'Hãng xe thử']);
        config(['filesystems.disks.s3.url' => 'https://media.example.test']);

        $image = $admin->mediaFiles()->create([
            'object_key' => 'images/products/extra.webp', 'original_name' => 'extra.webp',
            'mime_type' => 'image/webp', 'size' => 10, 'is_public' => true,
        ]);
        $video = $admin->mediaFiles()->create([
            'object_key' => 'images/products/demo.mp4', 'original_name' => 'demo.mp4',
            'mime_type' => 'video/mp4', 'size' => 10, 'is_public' => true,
        ]);
        $unavailable = $other->mediaFiles()->create([
            'object_key' => 'images/products/other.mp4', 'original_name' => 'other.mp4',
            'mime_type' => 'video/mp4', 'size' => 10, 'is_public' => true,
        ]);

        $this->actingAs($admin);
        $this->get(ProductResource::getUrl())->assertOk()->assertSee(ProductResource::getUrl('create'));
        $this->get(ProductResource::getUrl('create'))->assertOk()
            ->assertSee('Hình ảnh và video')
            ->assertSee('Model tương thích');
        $this->assertTrue(ForkliftModelResource::shouldRegisterNavigation());

        $create = Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Sản phẩm nhiều media',
                'slug' => 'san-pham-nhieu-media',
                'category_id' => $category->id,
                'gallery' => [['url' => '/catalog/anh-cu.webp']],
            ])
            ->callAction(TestAction::make('createOption')->schemaComponent('forkliftModels'), [
                'brand_id' => $brand->id,
                'code' => 'TEST-25',
            ])->assertHasNoFormErrors();

        $model = ForkliftModel::where('code', 'TEST-25')->sole();
        $attach = TestAction::make('attachMedia')->schemaComponent('productMediaActions');
        Livewire::test(MediaImageGrid::class, ['multiple' => true, 'includeVideos' => true])
            ->assertSee('Tìm theo tên tệp')
            ->assertSee('extra.webp')
            ->assertSee('Xem video demo.mp4')
            ->assertDontSee('other.mp4')
            ->set('search', 'demo')
            ->assertSee('Xem video demo.mp4')
            ->assertDontSee('extra.webp');

        Livewire::test(MediaImageGrid::class)->assertSee('extra.webp')->assertDontSee('demo.mp4');

        $create->mountAction($attach)
            ->callMountedAction()->assertHasFormErrors(['media_ids' => 'required'])
            ->unmountAction();

        $create->callAction($attach, ['media_ids' => [$unavailable->id]])->assertHasFormErrors(['media_ids']);
        $create->unmountAction()
            ->callAction($attach, ['media_ids' => [$video->id, $image->id]])
            ->assertHasNoFormErrors()
            ->call('create')->assertHasNoFormErrors();

        $product = Product::where('slug', 'san-pham-nhieu-media')->sole();
        $this->assertSame($model->id, $product->forkliftModels()->sole()->id);
        $this->assertSame(['/catalog/anh-cu.webp', $video->publicUrl(), $image->publicUrl()], $product->gallery);
        $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertOk()
            ->assertSee('Chỉnh sửa sản phẩm');

        $edit = Livewire::test(EditProduct::class, ['record' => $product->id])
            ->callAction(TestAction::make('editForkliftModel')->schemaComponent('forkliftModels'), [
                'model_id' => $model->id,
                'brand_id' => $brand->id,
                'code' => 'TEST-30',
            ])->assertHasNoFormErrors()
            ->fillForm(['name' => 'Sản phẩm đã sửa', 'price_vnd' => 400000]);

        [, $videoItem, $imageItem] = array_keys($edit->get('data.gallery'));
        $coverAction = fn (int|string $item) => TestAction::make('setCover')->schemaComponent('gallery')->arguments(['item' => $item]);
        $edit->assertActionHidden($coverAction($videoItem))
            ->callAction($coverAction($imageItem))
            ->assertSet('data.image_path', $image->publicUrl())
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('TEST-30', $model->fresh()->code);
        $this->assertSame('Sản phẩm đã sửa', $product->fresh()->name);
        $this->assertSame($product->gallery, $product->fresh()->gallery);
        $this->assertSame($image->publicUrl(), $product->fresh()->image_path);
        $this->assertSame($model->id, $product->forkliftModels()->sole()->id);
    }

    public function test_rich_editor_inserts_uploaded_images_from_the_media_library(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        config([
            'filesystems.disks.s3.key' => 'test',
            'filesystems.disks.s3.secret' => 'test',
            'filesystems.disks.s3.bucket' => 'test',
            'filesystems.disks.s3.endpoint' => 'https://s3.example.test',
            'filesystems.disks.s3.url' => 'https://media.example.test',
        ]);

        $storage = $this->createMock(MediaStorage::class);
        $storage->expects($this->once())->method('store')
            ->willReturnCallback(function (UploadedFile $upload, User $owner, string $directory) use ($admin): MediaFile {
                $this->assertTrue($owner->is($admin));
                $this->assertSame('products', $directory);

                return $owner->mediaFiles()->create([
                    'object_key' => 'images/products/content.gif',
                    'original_name' => $upload->getClientOriginalName(),
                    'mime_type' => 'image/gif',
                    'size' => $upload->getSize(),
                    'is_public' => true,
                ]);
            });
        $this->instance(MediaStorage::class, $storage);

        $gif = base64_decode('R0lGODlhAQABAPAAAAAAAAAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==');
        $selection = ['type' => 'text', 'anchor' => 1, 'head' => 1];
        $this->actingAs($admin);

        Livewire::test(CreateProduct::class)
            ->mountAction(TestAction::make('insertLibraryImage')->schemaComponent('description_html')
                ->arguments(['editorSelection' => $selection]))
            ->set('mountedActions.0.data.source', 'upload')
            ->set('mountedActions.0.data.file', UploadedFile::fake()->createWithContent('content.gif', $gif))
            ->callMountedAction()->assertHasNoFormErrors()
            ->assertDispatched('run-rich-editor-commands', function (string $name, array $parameters) use ($selection): bool {
                return $parameters['editorSelection'] === $selection
                    && $parameters['commands'][0]['arguments'][0]['attrs']['src'] === 'https://media.example.test/images/products/content.gif';
            });

        $this->assertSame('content.gif', $admin->mediaFiles()->sole()->original_name);
    }

    public function test_product_gallery_keeps_successful_uploads_when_one_file_fails(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        config([
            'filesystems.disks.s3.key' => 'test',
            'filesystems.disks.s3.secret' => 'test',
            'filesystems.disks.s3.bucket' => 'test',
            'filesystems.disks.s3.endpoint' => 'https://s3.example.test',
            'filesystems.disks.s3.url' => 'https://media.example.test',
        ]);

        $file = $admin->mediaFiles()->create([
            'object_key' => 'images/products/first.gif', 'original_name' => 'first.gif',
            'mime_type' => 'image/gif', 'size' => 42, 'is_public' => true,
        ]);

        $storage = $this->createMock(MediaStorage::class);
        $storage->expects($this->exactly(2))->method('store')
            ->willReturnCallback(function (UploadedFile $upload, User $owner, string $directory) use ($admin, $file) {
                $this->assertTrue($owner->is($admin));
                $this->assertSame('products', $directory);

                if ($upload->getClientOriginalName() === 'second.gif') {
                    throw new RuntimeException('Storage unavailable');
                }

                $this->assertSame('first.gif', $upload->getClientOriginalName());

                return $file;
            });
        $this->instance(MediaStorage::class, $storage);

        $gif = base64_decode('R0lGODlhAQABAPAAAAAAAAAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==');

        $this->actingAs($admin);
        Livewire::test(CreateProduct::class)
            ->mountAction(TestAction::make('uploadMedia')->schemaComponent('productMediaActions'))
            ->set('mountedActions.0.data.files', [
                UploadedFile::fake()->createWithContent('first.gif', $gif),
                UploadedFile::fake()->createWithContent('second.gif', $gif),
            ])
            ->callMountedAction()->assertHasNoFormErrors()
            ->assertNotified('Không thêm được 1 tệp')
            ->assertSet('data.gallery', fn ($gallery): bool => array_column($gallery, 'url') === [$file->publicUrl()]);
    }

    public function test_product_preview_renders_current_form_without_saving(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = Category::create(['name' => 'Danh mục xem trước', 'slug' => 'danh-muc-xem-truoc']);
        $product = Product::create([
            'name' => 'Tên đã lưu',
            'slug' => 'san-pham-xem-truoc',
            'category_id' => $category->id,
            'is_published' => false,
        ]);

        $create = Livewire::test(CreateProduct::class)
            ->mountAction(TestAction::make('previewProduct')->schemaComponent('form-actions', 'content'));
        $this->assertStringContainsString('<h1>Sản phẩm chưa đặt tên</h1>', $this->productPreviewHtml($create->effects['partials']['action-modals'] ?? ''));

        $edit = Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm([
                'name' => 'Tên đang chỉnh sửa',
                'description_html' => '<p>Nội dung xem trước</p><script>alert(1)</script>',
                'image_path' => '/catalog/workshop.webp',
                'gallery' => [['url' => '/catalog/video.mp4']],
                'specifications' => ['Chất liệu' => 'Thép'],
                'variants_enabled' => true,
                'variants' => [['name' => 'Loại lớn', 'price_vnd' => 550000, 'stock_quantity' => 3]],
                'is_published' => true,
            ])
            ->mountAction(TestAction::make('previewProduct')->schemaComponent('form-actions', 'content'));

        $preview = $this->productPreviewHtml($edit->effects['partials']['action-modals'] ?? '');
        $this->assertStringContainsString('<h1>Tên đang chỉnh sửa</h1>', $preview);
        $this->assertStringContainsString('<p>Nội dung xem trước</p>', $preview);
        $this->assertStringContainsString('catalog/workshop.webp', $preview);
        $this->assertStringContainsString('catalog/video.mp4', $preview);
        $this->assertStringContainsString('<dt>Chất liệu</dt><dd>Thép</dd>', $preview);
        $this->assertStringContainsString('Loại lớn', $preview);
        $this->assertStringContainsString('550.000 ₫', $preview);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $preview);
        $this->assertStringNotContainsString('method="post"', $preview);
        $this->assertSame('Tên đã lưu', $product->fresh()->name);
        $this->assertFalse($product->fresh()->is_published);
        $this->assertFalse($product->variants()->exists());
        $this->assertSame(1, Product::where('category_id', $category->id)->count());
    }

    private function productPreviewHtml(string $html): string
    {
        preg_match('/<iframe\b[^>]*?srcdoc="([^"]+)"/s', $html, $match);
        $this->assertArrayHasKey(1, $match);

        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
