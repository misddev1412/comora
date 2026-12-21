<?php

namespace Tests\Feature;

use App\Admin\CreateAccount;
use App\Filament\Pages\NotificationSettings;
use App\Filament\Pages\OperationsDashboard;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\UserResource;
use App\Inventory\AdjustStock;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Notifications\AccountChanged;
use App\Notifications\AccountCreated;
use App\Notifications\AdminUrl;
use App\Notifications\LowStock;
use App\Notifications\NotificationPreferences;
use App\Notifications\OrderCreated;
use App\Notifications\OrderNeedsFulfillment;
use App\Notifications\OrderPaymentRecorded;
use App\Notifications\QuoteRequested;
use App\Observers\StockObserver;
use App\Orders\CreateManualOrder;
use App\Orders\CreateOrderFromQuote;
use App\Orders\OrderInventory;
use App\Orders\ReconcileOrderPayment;
use Filament\Livewire\DatabaseNotifications;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\AdminTestCase;

class NotificationTest extends AdminTestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $sales;

    private User $warehouse;

    private User $accounting;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true, 'name' => 'Quản trị A']);
        $this->sales = User::factory()->create(['staff_role' => 'sales', 'name' => 'Bán hàng A']);
        $this->warehouse = User::factory()->create(['staff_role' => 'warehouse', 'name' => 'Kho A']);
        $this->accounting = User::factory()->create(['staff_role' => 'accounting', 'name' => 'Kế toán A']);
    }

    public function test_storefront_quote_request_notifies_active_quote_managers_once_committed(): void
    {
        Notification::fake();
        $inactive = User::factory()->create(['staff_role' => 'sales', 'is_active' => false]);

        $quote = DB::transaction(function (): QuoteRequest {
            $quote = $this->quote();
            Notification::assertSentTimes(QuoteRequested::class, 0);

            return $quote;
        });

        foreach ([$this->admin, $this->sales] as $user) {
            Notification::assertSentTo($user, QuoteRequested::class, fn (QuoteRequested $notification, array $channels): bool => $notification->quoteId === $quote->id
                && $notification->itemCount === 1 && $channels === ['database']);
        }
        foreach ([$this->warehouse, $this->accounting, $inactive] as $user) {
            Notification::assertNotSentTo($user, QuoteRequested::class);
        }

        QuoteRequest::create(['reference' => Str::ulid(), 'legacy_id' => (string) Str::uuid(), 'customer_name' => 'Khách cũ', 'phone' => '0900000002', 'topic' => 'parts']);
        Notification::assertSentToTimes($this->sales, QuoteRequested::class, 1);
    }

    public function test_rolled_back_work_does_not_notify(): void
    {
        Notification::fake();
        $this->actingAs($this->sales);

        try {
            DB::transaction(function (): void {
                $this->quote();
                app(CreateManualOrder::class)->create($this->orderData(['status' => 'confirmed']));

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }

        $product = $this->product(['stock_quantity' => 8]);
        try {
            app(AdjustStock::class)->adjust($product, ['quantity' => 8, 'reason' => 'Không đổi'], $this->warehouse);
        } catch (ValidationException) {
        }

        Notification::assertNothingSent();
    }

    public function test_new_manual_order_notifies_order_viewers_except_the_actor_and_confirmed_orders_reach_the_warehouse(): void
    {
        Notification::fake();
        $this->actingAs($this->sales);

        $order = app(CreateManualOrder::class)->create($this->orderData(['status' => 'confirmed']));

        foreach ([$this->admin, $this->warehouse, $this->accounting] as $user) {
            Notification::assertSentTo($user, OrderCreated::class, fn (OrderCreated $notification): bool => $notification->orderId === $order->id
                && $notification->actorName === 'Bán hàng A' && ! $notification->fromQuote);
        }
        Notification::assertNotSentTo($this->sales, OrderCreated::class);

        Notification::assertSentTo($this->warehouse, OrderNeedsFulfillment::class, fn (OrderNeedsFulfillment $notification): bool => $notification->status === 'confirmed');
        Notification::assertSentTo($this->admin, OrderNeedsFulfillment::class);
        Notification::assertNotSentTo($this->accounting, OrderNeedsFulfillment::class);
        Notification::assertNotSentTo($this->sales, OrderNeedsFulfillment::class);
        Notification::assertNotSentTo($this->accounting, OrderPaymentRecorded::class);
    }

    public function test_status_changes_into_fulfillment_notify_the_warehouse_once(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        $order = $this->order(['status' => 'pending']);
        $inventory = app(OrderInventory::class);

        $inventory->update($order, ['status' => 'confirmed']);
        $inventory->update($order->fresh(), ['status' => 'processing']);
        $inventory->update($order->fresh(), ['status' => 'shipped']);

        Notification::assertSentToTimes($this->warehouse, OrderNeedsFulfillment::class, 1);
        Notification::assertNotSentTo($this->admin, OrderNeedsFulfillment::class);
        Notification::assertNotSentTo($this->warehouse, OrderCreated::class);
    }

    public function test_order_from_quote_notifies_order_viewers(): void
    {
        Notification::fake();
        $quote = $this->quote();
        $this->actingAs($this->admin);

        $order = app(CreateOrderFromQuote::class)->create($quote, [$quote->items()->sole()->id => 250000]);

        Notification::assertSentTo($this->sales, OrderCreated::class, fn (OrderCreated $notification): bool => $notification->fromQuote
            && $notification->number === $order->number);
        Notification::assertNotSentTo($this->admin, OrderCreated::class);
    }

    public function test_payments_notify_payment_history_holders_and_flag_full_payment(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        $order = $this->order(['status' => 'confirmed', 'total_vnd' => 1000, 'subtotal_vnd' => 1000]);
        $payments = app(ReconcileOrderPayment::class);

        $payments->record($order, 'receipt', ['amount_vnd' => '400', 'method' => 'cash', 'reference' => 'PT-01'], $this->admin);
        $payments->record($order->fresh(), 'receipt', ['amount_vnd' => '600', 'method' => 'cash', 'reference' => 'PT-02'], $this->admin);

        $sent = Notification::sent($this->accounting, OrderPaymentRecorded::class);
        $this->assertCount(2, $sent);
        $this->assertSame(['400.00', false], [$sent[0]->amount, $sent[0]->isFullyPaid()]);
        $this->assertSame(['600.00', true], [$sent[1]->amount, $sent[1]->isFullyPaid()]);
        Notification::assertNotSentTo($this->admin, OrderPaymentRecorded::class);
        Notification::assertNotSentTo($this->sales, OrderPaymentRecorded::class);
        Notification::assertNotSentTo($this->warehouse, OrderPaymentRecorded::class);
    }

    public function test_low_stock_after_adjustment_or_deduction_notifies_catalog_managers(): void
    {
        Notification::fake();
        config(['admin-notifications.low_stock_threshold' => 5]);
        $this->actingAs($this->warehouse);
        $product = $this->product(['stock_quantity' => 8]);
        $adjust = app(AdjustStock::class);

        $adjust->adjust($product, ['quantity' => 3, 'reason' => 'Kiểm kê'], $this->warehouse);
        $adjust->adjust($product, ['quantity' => 2, 'reason' => 'Kiểm kê'], $this->warehouse);

        Notification::assertSentToTimes($this->admin, LowStock::class, 1);
        Notification::assertSentTo($this->admin, LowStock::class, fn (LowStock $notification): bool => $notification->quantity === 3
            && $notification->productId === $product->id && $notification->actorName === 'Kho A');
        Notification::assertNotSentTo($this->warehouse, LowStock::class);
        Notification::assertNotSentTo($this->sales, LowStock::class);

        $configurable = $this->product(['variants_enabled' => true]);
        $variant = $configurable->variants()->create(['name' => '80 mm', 'stock_quantity' => 6]);
        $order = $this->order(['status' => 'pending']);
        $order->items()->create([
            'product_id' => $configurable->id, 'product_variant_id' => $variant->id, 'product_name' => $configurable->name,
            'variant_name' => $variant->name, 'quantity' => 2, 'unit_price_vnd' => 0, 'total_vnd' => 0,
        ]);
        $this->actingAs($this->sales);
        app(OrderInventory::class)->update($order, ['status' => 'confirmed']);

        $this->assertSame(4, $variant->fresh()->stock_quantity);
        Notification::assertSentTo($this->warehouse, LowStock::class, fn (LowStock $notification): bool => $notification->label === $configurable->name.' · 80 mm'
            && $notification->quantity === 4);
    }

    public function test_low_stock_rule_only_fires_when_entering_the_range_or_running_out(): void
    {
        $this->assertTrue(StockObserver::becameLow(8, 5, 5));
        $this->assertTrue(StockObserver::becameLow(null, 2, 5));
        $this->assertTrue(StockObserver::becameLow(3, 0, 5));
        $this->assertFalse(StockObserver::becameLow(3, 2, 5));
        $this->assertFalse(StockObserver::becameLow(8, 6, 5));
        $this->assertFalse(StockObserver::becameLow(2, 4, 5));
        $this->assertFalse(StockObserver::becameLow(8, null, 5));
    }

    public function test_account_changes_notify_the_affected_user_but_not_for_their_own_changes(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);

        $this->sales->forceFill(['staff_role' => 'warehouse'])->save();
        $this->sales->forceFill(['password' => 'mat-khau-moi-12345'])->save();
        $this->sales->forceFill(['is_active' => false])->save();
        $this->sales->forceFill(['is_active' => true])->save();

        $changes = array_map(fn (AccountChanged $notification): string => $notification->change, Notification::sent($this->sales, AccountChanged::class)->all());
        $this->assertSame([AccountChanged::ROLE_CHANGED, AccountChanged::PASSWORD_CHANGED, AccountChanged::DEACTIVATED, AccountChanged::REACTIVATED], $changes);
        Notification::assertSentTo($this->sales, AccountChanged::class, fn (AccountChanged $notification): bool => $notification->change === AccountChanged::ROLE_CHANGED
            && $notification->roleBefore === 'Bán hàng' && $notification->roleAfter === 'Kho' && $notification->actorName === 'Quản trị A');

        $this->actingAs($this->warehouse);
        $this->warehouse->forceFill(['password' => 'mat-khau-cua-toi-123'])->save();
        Notification::assertNotSentTo($this->warehouse, AccountChanged::class);
    }

    public function test_new_accounts_notify_other_account_managers(): void
    {
        Notification::fake();
        $otherAdmin = User::factory()->create(['is_admin' => true]);
        Notification::assertSentTo($this->admin, AccountCreated::class, fn (AccountCreated $notification): bool => $notification->userId === $otherAdmin->id);
        $this->actingAs($this->admin);

        $user = app(CreateAccount::class)->create(['name' => 'Nhân viên mới', 'email' => Str::ulid().'@example.com', 'password' => 'mat-khau-12345678'], false, 'sales', $this->admin);

        Notification::assertSentTo($otherAdmin, AccountCreated::class, fn (AccountCreated $notification): bool => $notification->userId === $user->id
            && $notification->role === 'Bán hàng' && $notification->actorName === 'Quản trị A');
        Notification::assertNotSentTo($this->admin, AccountCreated::class, fn (AccountCreated $notification): bool => $notification->userId === $user->id);
        Notification::assertNotSentTo($user, AccountCreated::class);
        Notification::assertNotSentTo($this->sales, AccountCreated::class);
    }

    public function test_preferences_choose_channels_per_type(): void
    {
        Notification::fake();
        NotificationPreferences::save($this->sales, ['quote_created' => ['database' => false, 'mail' => true]]);
        NotificationPreferences::save($this->admin, ['quote_created' => ['database' => false, 'mail' => false]]);

        $this->quote();

        Notification::assertSentTo($this->sales, QuoteRequested::class, fn ($notification, array $channels): bool => $channels === ['mail']);
        Notification::assertNotSentTo($this->admin, QuoteRequested::class);

        $this->assertSame(['database' => true, 'mail' => false], NotificationPreferences::forUser($this->admin->fresh())['order_created']);
        $this->assertSame(['quote_created', 'order_created', 'account_changed'], NotificationPreferences::eligibleTypes($this->sales));
        $this->assertSame(['order_created', 'order_fulfillment', 'low_stock', 'account_changed'], NotificationPreferences::eligibleTypes($this->warehouse));
    }

    public function test_panel_notifications_are_stored_at_once_and_emails_are_queued(): void
    {
        config(['queue.default' => 'database']);
        NotificationPreferences::save($this->sales, ['quote_created' => ['database' => true, 'mail' => true]]);
        $jobs = DB::table('jobs')->count();

        $quote = $this->quote();

        $stored = $this->sales->notifications()->sole();
        $this->assertSame('quote_created', $stored->type);
        $this->assertSame('filament', $stored->data['format']);
        $this->assertSame('Yêu cầu báo giá mới từ Khách báo giá', $stored->data['title']);
        $this->assertSame(AdminUrl::quote($quote->reference, $quote->id), $stored->data['actions'][0]['url']);
        $this->assertNull($stored->read_at);

        $queued = DB::table('jobs')->orderBy('id')->skip($jobs)->take(10)->get();
        $commands = $queued->map(fn ($job): object => unserialize(json_decode($job->payload, true)['data']['command']));
        $this->assertCount(1, $commands);
        $this->assertInstanceOf(SendQueuedNotifications::class, $commands[0]);
        $this->assertSame(['mail'], $commands[0]->channels);
        $this->assertInstanceOf(QuoteRequested::class, $commands[0]->notification);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->admin->id)->where('type', 'quote_created')->count());
    }

    public function test_panel_shows_the_notification_bell_and_unread_notifications(): void
    {
        $this->quote();
        $this->actingAs($this->sales);

        $this->get(OperationsDashboard::getUrl())->assertOk()->assertSee('database-notifications', escape: false);

        Livewire::test(DatabaseNotifications::class)
            ->set('isOpen', true)
            ->assertSee('Yêu cầu báo giá mới từ Khách báo giá')
            ->assertSee('Mở yêu cầu');
        $this->assertSame(1, $this->sales->unreadNotifications()->count());
    }

    public function test_admin_links_match_panel_routes_and_work_from_the_storefront_surface(): void
    {
        $links = [
            AdminUrl::order('DH-01', 7),
            AdminUrl::quote('Q-01', 8),
            AdminUrl::product(9),
            AdminUrl::user(10),
            AdminUrl::profile(),
        ];

        $this->assertSame([
            $this->path(OrderResource::getUrl(parameters: ['search' => 'DH-01', 'tableAction' => 'edit', 'tableActionRecord' => 7])),
            $this->path(QuoteRequestResource::getUrl(parameters: ['search' => 'Q-01', 'tableAction' => 'edit', 'tableActionRecord' => 8])),
            $this->path(ProductResource::getUrl('edit', ['record' => 9])),
            $this->path(UserResource::getUrl('edit', ['record' => 10])),
            '/profile',
        ], $links);

        config(['app.surface' => 'app', 'admin-notifications.admin_url' => 'https://admin.example.com/']);
        $this->assertSame($links, [
            AdminUrl::order('DH-01', 7),
            AdminUrl::quote('Q-01', 8),
            AdminUrl::product(9),
            AdminUrl::user(10),
            AdminUrl::profile(),
        ]);
        $this->assertSame('https://admin.example.com/products/9/edit', AdminUrl::absolute(AdminUrl::product(9)));

        config(['admin-notifications.admin_url' => null]);
        $this->assertNull(AdminUrl::absolute('/products/9/edit'));
    }

    public function test_every_panel_user_manages_their_own_notification_settings(): void
    {
        $this->actingAs($this->warehouse);
        $this->get(NotificationSettings::getUrl())->assertOk()
            ->assertSee('Cài đặt thông báo')->assertSee('Tồn kho thấp')->assertSee('Trong admin')
            ->assertDontSee('Yêu cầu báo giá mới');

        Livewire::test(NotificationSettings::class)
            ->assertSet('data.low_stock', ['database' => true, 'mail' => false])
            ->set('data.low_stock.database', false)
            ->set('data.low_stock.mail', true)
            ->call('save')
            ->assertNotified('Đã lưu cài đặt thông báo');

        $preferences = $this->warehouse->fresh()->notification_preferences;
        $this->assertEquals(['database' => false, 'mail' => true], $preferences['low_stock']);
        $this->assertEquals(['database' => true, 'mail' => false], $preferences['order_created']);
        $this->assertArrayNotHasKey('quote_created', $preferences);
    }

    public function test_read_notifications_are_pruned_after_the_retention_period(): void
    {
        $this->quote();
        $this->quote();
        $this->quote();
        [$old, $recent, $unread] = $this->sales->notifications()->get()->all();
        $old->forceFill(['read_at' => now()->subDays(91)])->save();
        $recent->forceFill(['read_at' => now()->subDays(10)])->save();
        $unread->forceFill(['created_at' => now()->subDays(200)])->save();

        $this->artisan('comora:prune-notifications')->assertSuccessful();

        $this->assertNull(DatabaseNotification::find($old->id));
        $this->assertNotNull(DatabaseNotification::find($recent->id));
        $this->assertNotNull(DatabaseNotification::find($unread->id));
    }

    private function quote(): QuoteRequest
    {
        return DB::transaction(function (): QuoteRequest {
            $quote = QuoteRequest::create(['reference' => (string) Str::ulid(), 'customer_name' => 'Khách báo giá', 'phone' => '0900000001', 'topic' => 'parts']);
            $quote->items()->create(['product_name' => 'Bánh xe PU', 'quantity' => 2]);

            return $quote;
        });
    }

    private function orderData(array $attributes = []): array
    {
        return $attributes + [
            'number' => 'NOTI-'.Str::ulid(), 'customer_name' => 'Khách đặt đơn', 'phone' => '0912345678',
            'subtotal_vnd' => 0, 'total_vnd' => 0, 'paid_vnd' => 0, 'payment_status' => 'pending', 'ordered_at' => now(),
        ];
    }

    private function order(array $attributes = []): Order
    {
        return Order::create($this->orderData($attributes));
    }

    private function product(array $attributes = []): Product
    {
        $id = (string) Str::ulid();
        $category = Category::create(['name' => 'Danh mục '.$id, 'slug' => 'noti-'.strtolower($id)]);

        return Product::create($attributes + ['category_id' => $category->id, 'slug' => 'noti-part-'.strtolower($id), 'name' => 'Mặt hàng '.$id]);
    }

    private function path(string $url): string
    {
        $parts = parse_url($url);

        return $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
