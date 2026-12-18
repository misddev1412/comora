<?php

namespace Tests\Feature;

use App\Filament\Pages\AccountActivities;
use App\Filament\Pages\AdminThemeBuilder;
use App\Filament\Pages\AdminThemePreview;
use App\Filament\Pages\ManageStorefrontMenus;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Pages\StorefrontAppearance;
use App\Filament\Pages\StorefrontContacts;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\BrandResource;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\ForkliftModelResource;
use App\Filament\Resources\MediaFileResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteRequestResource\Pages\ManageQuoteRequests;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AdminTestCase;

class AdminRolesTest extends AdminTestCase
{
    use DatabaseTransactions;

    public static function roles(): array
    {
        return [
            'sales' => ['sales', 200, 403, 403, 403],
            'warehouse' => ['warehouse', 403, 200, 403, 403],
            'accounting' => ['accounting', 403, 403, 200, 403],
            'administrator' => ['admin', 200, 200, 200, 200],
        ];
    }

    #[DataProvider('roles')]
    public function test_routes_and_navigation_follow_the_role(string $role, int $sales, int $catalog, int $history, int $admin): void
    {
        $user = $this->actor($role);
        $order = $this->order();

        foreach ([
            QuoteRequestResource::getUrl() => $sales,
            ProductResource::getUrl() => $catalog,
            ProductResource::getUrl('create') => $catalog,
            CategoryResource::getUrl() => $catalog,
            BrandResource::getUrl() => $catalog,
            ForkliftModelResource::getUrl() => $catalog,
            MediaFileResource::getUrl() => $catalog,
            OrderResource::getUrl() => 200,
            OrderResource::getUrl('history', ['record' => $order]) => $history,
            ArticleResource::getUrl() => $admin,
            UserResource::getUrl() => $admin,
            UserResource::getUrl('create') => $admin,
            UserResource::getUrl('edit', ['record' => $user]) => $admin,
            AccountActivities::getUrl() => $admin,
            StorefrontContacts::getUrl() => $admin,
            StorefrontAppearance::getUrl() => $admin,
            ManageStorefrontMenus::getUrl() => $admin,
            AdminThemeBuilder::getUrl() => $admin,
            AdminThemePreview::getUrl() => $admin,
            route('admin.storefront-live.media.index', ['type' => 'image']) => $admin,
        ] as $url => $status) {
            $this->get($url)->assertStatus($status);
        }

        $dashboard = $this->get(OperationsDashboard::getUrl())->assertOk();
        if ($role === 'admin') {
            $dashboard->assertSee('Số liệu vận hành');
        } else {
            $dashboard->assertSee($user->adminRoleLabel())->assertDontSee('Số liệu vận hành')->assertDontSee(UserResource::getUrl());
        }
    }

    public function test_sales_can_process_quotes_create_orders_and_change_contact_details_only(): void
    {
        $this->actor('sales');
        $quote = QuoteRequest::create([
            'reference' => Str::ulid(), 'customer_name' => 'Khách báo giá', 'phone' => '0900000001', 'topic' => 'parts',
        ]);
        $line = $quote->items()->create(['product_name' => 'Phụ tùng', 'quantity' => 1, 'price_vnd' => 5000]);

        Livewire::test(ManageQuoteRequests::class)
            ->callAction(TestAction::make('markContacted')->table($quote))
            ->assertHasNoActionErrors()
            ->assertActionHidden('exportCsv')
            ->assertActionHidden(TestAction::make('delete')->table($quote))
            ->callAction(TestAction::make('convertToOrder')->table($quote), ['prices' => [$line->id => 5000]])
            ->assertHasNoActionErrors();
        $this->assertNotNull($quote->fresh()->order);

        $list = Livewire::test(ListOrders::class)
            ->callAction('create', [
                'number' => 'ROLE-SALES', 'customer_name' => 'Khách bán hàng', 'total_vnd' => 5000,
                'status' => 'confirmed', 'paid_vnd' => 5000, 'payment_status' => 'paid', 'tracking_number' => 'DENIED',
            ])
            ->assertHasNoActionErrors();
        $order = Order::where('number', 'ROLE-SALES')->sole();
        $list
            ->assertActionHidden(TestAction::make('updateProgress')->table($order))
            ->assertActionHidden(TestAction::make('recordPayment')->table($order))
            ->assertActionHidden(TestAction::make('recordRefund')->table($order))
            ->assertActionHidden(TestAction::make('updateStatus')->table()->bulk())
            ->assertActionHidden(TestAction::make('delete')->table($order))
            ->assertActionHidden('exportCsv')
            ->mountAction(TestAction::make('recordPayment')->table($order))
            ->assertActionNotMounted()
            ->callAction(TestAction::make('edit')->table($order), [
                'phone' => '0912345678', 'status' => 'confirmed', 'total_vnd' => 7000, 'paid_vnd' => 5000, 'tracking_number' => 'DENIED',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id, 'phone' => '0912345678', 'status' => 'pending', 'payment_status' => 'pending',
            'total_vnd' => 5000, 'paid_vnd' => 0, 'tracking_number' => null,
        ]);
    }

    public function test_warehouse_can_edit_stock_and_fulfill_orders_without_access_to_payments(): void
    {
        $this->actor('warehouse');
        $category = Category::create(['name' => 'Danh mục kho', 'slug' => 'roles-category']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Phụ tùng kho', 'slug' => 'roles-product', 'stock_quantity' => 8]);
        $order = $this->order();
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 2, 'unit_price_vnd' => 2500, 'total_vnd' => 5000,
        ]);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['stock_quantity' => 9, 'stock_reason' => 'Kiểm kê kho'])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(ListOrders::class)
            ->assertActionHidden('create')
            ->assertActionHidden(TestAction::make('edit')->table($order))
            ->assertActionHidden(TestAction::make('recordPayment')->table($order))
            ->assertActionHidden(TestAction::make('recordRefund')->table($order))
            ->assertTableColumnHidden('paid_vnd')
            ->mountAction(TestAction::make('recordPayment')->table($order))
            ->assertActionNotMounted()
            ->callAction(TestAction::make('updateProgress')->table($order), [
                'status' => 'confirmed', 'shipping_carrier' => 'Giao vận thử', 'tracking_number' => 'ROLE-WAREHOUSE',
                'paid_vnd' => 5000, 'payment_status' => 'paid',
            ])
            ->assertHasNoActionErrors();
        $this->assertSame(7, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id, 'shipping_carrier' => 'Giao vận thử', 'tracking_number' => 'ROLE-WAREHOUSE',
            'payment_status' => 'pending', 'paid_vnd' => 0,
        ]);

        Livewire::test(ListOrders::class)->callTableBulkAction('updateStatus', [$order], ['status' => 'cancelled'])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame(9, $product->fresh()->stock_quantity);
    }

    public function test_accounting_can_record_payments_and_view_history_without_changing_fulfillment(): void
    {
        $actor = $this->actor('accounting');
        $order = $this->order();

        Livewire::test(ListOrders::class)
            ->assertActionHidden('create')
            ->assertActionHidden(TestAction::make('edit')->table($order))
            ->assertActionHidden(TestAction::make('updateProgress')->table($order))
            ->assertActionHidden(TestAction::make('updateStatus')->table()->bulk())
            ->assertTableColumnHidden('phone')
            ->mountAction(TestAction::make('updateProgress')->table($order))
            ->assertActionNotMounted()
            ->callAction(TestAction::make('recordPayment')->table($order), ['amount_vnd' => 2500, 'method' => 'cash', 'reference' => 'ROLE-PAYMENT', 'status' => 'shipped'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id, 'payment_status' => 'partially_paid', 'paid_vnd' => 2500, 'status' => 'pending',
        ]);
        $this->get(OrderResource::getUrl('history', ['record' => $order]))->assertOk()->assertSee($actor->name);
    }

    public function test_administrator_can_assign_change_and_revoke_staff_access(): void
    {
        $this->actor('admin');
        $create = Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Nhân viên thử', 'email' => 'roles-staff@example.test', 'staff_role' => 'admin',
                'password' => 'Test-Staff-Roles-2026!', 'password_confirmation' => 'Test-Staff-Roles-2026!',
            ])
            ->call('create')
            ->assertHasFormErrors(['staff_role']);
        $create->fillForm(['staff_role' => 'sales'])->call('create')->assertHasNoFormErrors();

        $staff = User::where('email', 'roles-staff@example.test')->sole();
        $this->assertSame('sales', $staff->staff_role);
        $this->assertFalse($staff->is_admin);

        $edit = Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()]);
        $edit->fillForm(['staff_role' => 'accounting'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('accounting', $staff->fresh()->staff_role);
        $edit->fillForm(['staff_role' => null])->call('save')->assertHasNoFormErrors();
        $this->actingAs($staff->fresh())->get(OperationsDashboard::getUrl())->assertForbidden();
    }

    public function test_warehouse_cannot_change_an_order_into_or_out_of_refunded_status(): void
    {
        $this->actor('warehouse');
        $pending = $this->order();
        $refunded = $this->order();
        $refunded->update(['status' => 'refunded']);

        Livewire::test(ListOrders::class)
            ->callAction(TestAction::make('updateProgress')->table($pending), ['status' => 'refunded'])
            ->assertHasActionErrors(['status']);

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('updateStatus', [$pending, $refunded], ['status' => 'cancelled'])
            ->assertHasTableBulkActionErrors(['status']);

        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame('refunded', $refunded->fresh()->status);
    }

    public function test_an_open_settings_page_rechecks_access_after_a_role_change(): void
    {
        $admin = $this->actor('admin');
        $page = Livewire::test(StorefrontContacts::class)->assertOk();

        $admin->forceFill(['is_admin' => false, 'staff_role' => 'sales'])->save();
        $this->actingAs($admin->fresh());

        $page->call('$refresh')->assertForbidden();
    }

    private function actor(string $role): User
    {
        $user = User::factory()->create($role === 'admin' ? ['is_admin' => true] : ['staff_role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    private function order(): Order
    {
        return Order::create([
            'number' => 'ROLE-'.Str::ulid(), 'customer_name' => 'Khách kiểm thử quyền', 'status' => 'pending',
            'subtotal_vnd' => 5000, 'total_vnd' => 5000, 'ordered_at' => now(),
        ]);
    }
}
