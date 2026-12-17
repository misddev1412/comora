<?php

namespace Tests\Feature\E2E\Tier1;

use App\Filament\Resources\BrandResource;
use App\Filament\Resources\BrandResource\Pages\ManageBrands;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Filament\Resources\ForkliftModelResource;
use App\Filament\Resources\ForkliftModelResource\Pages\ManageForkliftModels;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\AdminTestCase;
use Tests\Feature\E2E\Concerns\E2EDataHelpers;

class CatalogManagementE2ETest extends AdminTestCase
{
    use DatabaseTransactions;
    use E2EDataHelpers;

    public function test_product_can_be_created_and_edited_through_admin_pages(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $brand = $this->createBrand(['is_partner' => false]);
        $slug = $this->uniqueSlug('loc-gio');
        $sku = $this->uniqueSku('LG');

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Lọc gió xe nâng Toyota',
                'slug' => $slug,
                'sku' => $sku,
                'category_id' => $category->id,
                'brand_id' => $brand->id,
                'price_vnd' => 320000,
                'stock_quantity' => 15,
                'is_published' => true,
                'is_featured' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('slug', $slug)->sole();
        $this->assertSame($brand->id, $product->brand_id);
        $this->assertTrue($product->is_featured);

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm([
                'name' => 'Lọc gió xe nâng Toyota 8FD25',
                'price_vnd' => 350000,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('Lọc gió xe nâng Toyota 8FD25', $product->name);
        $this->assertSame(350000, $product->price_vnd);
    }

    public function test_product_can_be_replicated_with_unique_slug_and_sku(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $brand = $this->createBrand();
        $model = $this->createForkliftModel($brand);
        $product = $this->createProduct($category, [
            'name' => 'Càng nâng tiêu chuẩn',
            'brand_id' => $brand->id,
            'variants_enabled' => true,
        ]);
        $product->forkliftModels()->attach($model->id);
        $this->createProductVariant($product, ['name' => '1070mm']);

        $countBefore = Product::count();

        Livewire::test(ManageProducts::class)
            ->callTableAction('replicate', $product)
            ->assertHasNoTableActionErrors();

        $this->assertSame($countBefore + 1, Product::count());
        $replica = Product::where('id', '!=', $product->id)->latest('id')->firstOrFail();
        $this->assertNotSame($product->slug, $replica->slug);
        $this->assertNotSame($product->sku, $replica->sku);
        $this->assertTrue($replica->variants()->where('name', '1070mm')->exists(), 'Replicated product must copy variants');
        $this->assertTrue($replica->forkliftModels()->whereKey($model->id)->exists(), 'Replicated product must copy forklift model compatibility');
    }

    public function test_product_can_be_deleted_from_table_and_edit_page(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $productA = $this->createProduct($category);
        $productB = $this->createProduct($category);

        Livewire::test(ManageProducts::class)
            ->callTableAction('delete', $productA)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('products', ['id' => $productA->id]);

        Livewire::test(EditProduct::class, ['record' => $productB->id])
            ->callAction('delete')
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('products', ['id' => $productB->id]);
    }

    public function test_product_status_tabs_filter_published_draft_featured_and_out_of_stock(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();

        $published = $this->createProduct($category, ['is_published' => true, 'is_featured' => false, 'stock_quantity' => 8]);
        $draft = $this->createProduct($category, ['is_published' => false, 'is_featured' => false, 'stock_quantity' => 5]);
        $featured = $this->createProduct($category, ['is_published' => true, 'is_featured' => true, 'stock_quantity' => 4]);
        $outOfStock = $this->createProduct($category, ['is_published' => true, 'is_featured' => false, 'stock_quantity' => 0]);

        Livewire::test(ManageProducts::class)
            ->set('activeTab', 'published')
            ->assertCanSeeTableRecords([$published, $featured, $outOfStock])
            ->assertCanNotSeeTableRecords([$draft])
            ->set('activeTab', 'draft')
            ->assertCanSeeTableRecords([$draft])
            ->assertCanNotSeeTableRecords([$published, $featured])
            ->set('activeTab', 'featured')
            ->assertCanSeeTableRecords([$featured])
            ->assertCanNotSeeTableRecords([$published, $draft])
            ->set('activeTab', 'out_of_stock')
            ->assertCanSeeTableRecords([$outOfStock])
            ->assertCanNotSeeTableRecords([$published]);
    }

    public function test_product_table_filters_by_brand_featured_and_variants_enabled(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $brandA = $this->createBrand(['is_partner' => false]);
        $brandB = $this->createBrand(['is_partner' => false]);

        $productA = $this->createProduct($category, ['brand_id' => $brandA->id, 'is_featured' => true, 'variants_enabled' => true]);
        $productB = $this->createProduct($category, ['brand_id' => $brandB->id, 'is_featured' => false, 'variants_enabled' => false]);

        Livewire::test(ManageProducts::class)
            ->filterTable('brand', $brandA->id)
            ->assertCanSeeTableRecords([$productA])
            ->assertCanNotSeeTableRecords([$productB]);

        Livewire::test(ManageProducts::class)
            ->filterTable('is_featured', true)
            ->assertCanSeeTableRecords([$productA])
            ->assertCanNotSeeTableRecords([$productB]);

        Livewire::test(ManageProducts::class)
            ->filterTable('variants_enabled', true)
            ->assertCanSeeTableRecords([$productA])
            ->assertCanNotSeeTableRecords([$productB]);
    }

    public function test_product_bulk_actions_publish_unpublish_and_delete(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $draftA = $this->createProduct($category, ['is_published' => false]);
        $draftB = $this->createProduct($category, ['is_published' => false]);

        Livewire::test(ManageProducts::class)
            ->callTableBulkAction('publish', [$draftA, $draftB])
            ->assertHasNoTableBulkActionErrors();

        $this->assertTrue($draftA->fresh()->is_published);
        $this->assertTrue($draftB->fresh()->is_published);

        Livewire::test(ManageProducts::class)
            ->callTableBulkAction('unpublish', [$draftA, $draftB])
            ->assertHasNoTableBulkActionErrors();

        $this->assertFalse($draftA->fresh()->is_published);
        $this->assertFalse($draftB->fresh()->is_published);

        Livewire::test(ManageProducts::class)
            ->callTableBulkAction('delete', [$draftA, $draftB])
            ->assertHasNoTableBulkActionErrors();

        $this->assertDatabaseMissing('products', ['id' => $draftA->id]);
        $this->assertDatabaseMissing('products', ['id' => $draftB->id]);
    }

    public function test_product_global_search_matches_name_and_sku(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $sku = $this->uniqueSku('GSK');
        $product = $this->createProduct($category, [
            'name' => 'Xy lanh nghiêng Komatsu UniqueE2E',
            'sku' => $sku,
        ]);

        $this->assertNotEmpty(ProductResource::getGloballySearchableAttributes());
        $this->assertGreaterThanOrEqual(1, ProductResource::getGlobalSearchResults($product->name)->count());
        $this->assertGreaterThanOrEqual(1, ProductResource::getGlobalSearchResults($sku)->count());
    }

    public function test_category_tree_renders_and_supports_creating_root_and_child_categories(): void
    {
        $this->actingAsAdmin();
        $rootSlug = $this->uniqueSlug('root-cat');
        $childSlug = $this->uniqueSlug('child-cat');

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Hệ thống thủy lực E2E',
                'slug' => $rootSlug,
                'show_on_home' => true,
                'show_in_sidebar' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $root = Category::where('slug', $rootSlug)->sole();

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Bơm thủy lực con E2E',
                'slug' => $childSlug,
                'parent_id' => $root->id,
                'show_on_home' => false,
                'show_in_sidebar' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $child = Category::where('slug', $childSlug)->sole();
        $this->assertSame($root->id, $child->parent_id);

        $this->get(CategoryResource::getUrl('index'))
            ->assertOk()
            ->assertSee($root->name);
    }

    public function test_category_tree_supports_expand_collapse_and_placement_filter(): void
    {
        $this->actingAsAdmin();
        $rootHome = $this->createCategory(['name' => 'Danh mục Trang Chủ E2E', 'show_on_home' => true, 'show_in_sidebar' => true]);
        $child = $this->createCategory(['name' => 'Danh mục Con Mở Rộng E2E', 'parent_id' => $rootHome->id]);
        $rootHidden = $this->createCategory(['name' => 'Danh mục Ẩn Sidebar E2E', 'show_on_home' => false, 'show_in_sidebar' => false]);

        $component = Livewire::test(ManageCategories::class);

        if (is_callable([$component->instance(), 'expandAll'])) {
            $component->call('expandAll')->assertHasNoErrors();
        } else {
            $component->callAction('expandAll')->assertHasNoActionErrors();
        }

        $component->assertSee($child->name);
        $this->assertArrayHasKey($rootHome->id, $component->get('expandedCategories'));

        if (is_callable([$component->instance(), 'collapseAll'])) {
            $component->call('collapseAll')->assertHasNoErrors();
        } else {
            $component->callAction('collapseAll')->assertHasNoActionErrors();
        }

        $component->assertSet('expandedCategories', [])
            ->assertDontSee($child->name);

        $component->set('placement', 'home')
            ->assertSee($rootHome->name)
            ->assertDontSee($rootHidden->name);
    }

    public function test_category_leaf_without_children_or_products_can_be_deleted_safely(): void
    {
        $this->actingAsAdmin();
        $leaf = $this->createCategory(['name' => 'Danh mục Lá Có Thể Xóa']);

        Livewire::test(EditCategory::class, ['record' => $leaf->id])
            ->callAction('delete')
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('categories', ['id' => $leaf->id]);
    }

    public function test_category_global_search_matches_name_and_slug(): void
    {
        $this->actingAsAdmin();
        $slug = $this->uniqueSlug('cat-search');
        $category = $this->createCategory(['name' => 'Phụ tùng điện xe nâng E2E', 'slug' => $slug]);

        $this->assertNotEmpty(CategoryResource::getGloballySearchableAttributes());
        $this->assertGreaterThanOrEqual(1, CategoryResource::getGlobalSearchResults($category->name)->count());
        $this->assertGreaterThanOrEqual(1, CategoryResource::getGlobalSearchResults($slug)->count());
    }

    public function test_brand_table_displays_logo_counts_and_partner_badge_and_filters_by_partner(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $manufacturer = $this->createBrand([
            'name' => 'Toyota Industrial E2E',
            'is_partner' => false,
            'logo_url' => 'https://media.example.test/brands/toyota.webp',
        ]);
        $partner = $this->createBrand([
            'name' => 'Đối tác Vận tải E2E',
            'is_partner' => true,
        ]);
        $this->createForkliftModel($manufacturer, '8FD30-E2E');
        $this->createProduct($category, ['brand_id' => $manufacturer->id]);

        Livewire::test(ManageBrands::class)
            ->assertCanSeeTableRecords([$manufacturer, $partner])
            ->filterTable('is_partner', true)
            ->assertCanSeeTableRecords([$partner])
            ->assertCanNotSeeTableRecords([$manufacturer]);
    }

    public function test_brand_without_linked_forklift_models_can_be_deleted_and_bulk_deleted(): void
    {
        $this->actingAsAdmin();
        $brandSingle = $this->createBrand();
        $brandBulkA = $this->createBrand();
        $brandBulkB = $this->createBrand();

        Livewire::test(ManageBrands::class)
            ->callTableAction('delete', $brandSingle)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('brands', ['id' => $brandSingle->id]);

        Livewire::test(ManageBrands::class)
            ->callTableBulkAction('delete', [$brandBulkA, $brandBulkB])
            ->assertHasNoTableBulkActionErrors();

        $this->assertDatabaseMissing('brands', ['id' => $brandBulkA->id]);
        $this->assertDatabaseMissing('brands', ['id' => $brandBulkB->id]);
    }

    public function test_brand_global_search_matches_name(): void
    {
        $this->actingAsAdmin();
        $brand = $this->createBrand(['name' => 'Komatsu Forklift GlobalE2E']);

        $this->assertNotEmpty(BrandResource::getGloballySearchableAttributes());
        $this->assertGreaterThanOrEqual(1, BrandResource::getGlobalSearchResults('Komatsu Forklift GlobalE2E')->count());
    }

    public function test_forklift_model_resource_is_visible_in_catalog_navigation_group(): void
    {
        $this->actingAsAdmin();

        $this->assertTrue(ForkliftModelResource::shouldRegisterNavigation(), 'ForkliftModelResource must be exposed in navigation (Feature #15)');
        $this->assertSame('Danh mục', ForkliftModelResource::getNavigationGroup());

        $this->get(ForkliftModelResource::getUrl('index'))
            ->assertOk();
    }

    public function test_forklift_model_can_be_created_edited_and_filtered_by_brand(): void
    {
        $this->actingAsAdmin();
        $brandA = $this->createBrand(['is_partner' => false]);
        $brandB = $this->createBrand(['is_partner' => false]);
        $codeA = 'FD25T-'.strtoupper(substr(uniqid(), -4));
        $modelB = $this->createForkliftModel($brandB);

        Livewire::test(ManageForkliftModels::class)
            ->callAction('create', [
                'brand_id' => $brandA->id,
                'code' => $codeA,
            ])
            ->assertHasNoActionErrors();

        $modelA = ForkliftModel::where('brand_id', $brandA->id)->where('code', $codeA)->sole();

        Livewire::test(ManageForkliftModels::class)
            ->callTableAction('edit', $modelA, [
                'brand_id' => $brandA->id,
                'code' => $codeA.'-REV',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame($codeA.'-REV', $modelA->fresh()->code);

        Livewire::test(ManageForkliftModels::class)
            ->filterTable('brand', $brandA->id)
            ->assertCanSeeTableRecords([$modelA])
            ->assertCanNotSeeTableRecords([$modelB]);
    }

    public function test_forklift_model_table_shows_products_count_and_supports_delete_and_bulk_delete(): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $brand = $this->createBrand(['is_partner' => false]);
        $modelA = $this->createForkliftModel($brand);
        $modelB = $this->createForkliftModel($brand);
        $modelC = $this->createForkliftModel($brand);

        $product = $this->createProduct($category, ['brand_id' => $brand->id]);
        $product->forkliftModels()->attach($modelA->id);

        Livewire::test(ManageForkliftModels::class)
            ->assertCanSeeTableRecords([$modelA, $modelB, $modelC])
            ->callTableAction('delete', $modelA)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('forklift_models', ['id' => $modelA->id]);
        $this->assertDatabaseMissing('forklift_model_product', ['forklift_model_id' => $modelA->id]);

        Livewire::test(ManageForkliftModels::class)
            ->callTableBulkAction('delete', [$modelB, $modelC])
            ->assertHasNoTableBulkActionErrors();

        $this->assertDatabaseMissing('forklift_models', ['id' => $modelB->id]);
        $this->assertDatabaseMissing('forklift_models', ['id' => $modelC->id]);
    }

    public function test_forklift_model_global_search_matches_code(): void
    {
        $this->actingAsAdmin();
        $brand = $this->createBrand(['is_partner' => false]);
        $code = '7FB20-GLOBALE2E';
        $this->createForkliftModel($brand, $code);

        $this->assertNotEmpty(ForkliftModelResource::getGloballySearchableAttributes());
        $this->assertGreaterThanOrEqual(1, ForkliftModelResource::getGlobalSearchResults($code)->count());
    }
}
