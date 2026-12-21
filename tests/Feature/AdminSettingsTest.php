<?php

namespace Tests\Feature;

use App\Admin\Settings\AdminSettings;
use App\Filament\Pages\SystemSettings;
use App\Inventory\AdjustStock;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Notifications\LowStock;
use App\Notifications\NotificationPreferences;
use App\Notifications\TestMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\AdminTestCase;

class AdminSettingsTest extends AdminTestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true, 'name' => 'Quản trị Cài đặt']);
    }

    public function test_only_settings_managers_can_open_the_page(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'sales']));
        $this->get(SystemSettings::getUrl())->assertForbidden();

        $this->actingAs($this->admin);
        $this->get(SystemSettings::getUrl())->assertOk()
            ->assertSee('Cài đặt hệ thống')
            ->assertSee('Thông tin doanh nghiệp')
            ->assertSee('Gửi email thử');
    }

    public function test_saving_persists_values_clears_the_cache_and_updates_config(): void
    {
        $this->actingAs($this->admin);
        $settings = app(AdminSettings::class);
        $this->assertNull($settings->storedValue(AdminSettings::COMPANY_NAME));
        $this->assertTrue(Cache::has(AdminSettings::CACHE_KEY));

        Livewire::test(SystemSettings::class)
            ->fillForm([
                'low_stock_threshold' => 12,
                'polling_interval' => 'off',
                'prune_read_after_days' => 30,
                'default_mail_enabled' => true,
                'mail_from_name' => 'Comora Kho',
                'mail_from_address' => 'kho@comora.test',
                'mail_signature' => "Phòng kinh doanh\nComora",
                'company_name' => 'Công ty TNHH Comora',
                'company_phone' => '028 1234 5678',
                'company_address' => '1 Lê Lợi, Quận 1, TP.HCM',
                'company_tax_code' => '0312345678',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Đã lưu cài đặt hệ thống');

        // The cached copy from before the save was dropped and reloaded with the new values.
        $this->assertSame(12, Cache::get(AdminSettings::CACHE_KEY)[AdminSettings::LOW_STOCK_THRESHOLD] ?? null);
        $this->assertSame(12, json_decode(DB::table('admin_settings')->where('key', AdminSettings::LOW_STOCK_THRESHOLD)->value('value')));

        $settings = app(AdminSettings::class);
        $this->assertSame(12, $settings->lowStockThreshold());
        $this->assertNull($settings->pollingInterval());
        $this->assertSame(30, $settings->pruneReadAfterDays());
        $this->assertTrue($settings->defaultMailEnabled());
        $this->assertSame("Phòng kinh doanh\nComora", $settings->mailSignature());
        $this->assertSame(['Công ty TNHH Comora', 'Địa chỉ: 1 Lê Lợi, Quận 1, TP.HCM', 'Điện thoại: 028 1234 5678', 'Mã số thuế: 0312345678'], $settings->mailFooterLines());

        // Config readers such as the panel's notification polling follow the saved values.
        $this->assertNull(config('admin-notifications.polling_interval'));
        $this->assertSame(12, config('admin-notifications.low_stock_threshold'));
        $this->assertSame('kho@comora.test', config('mail.from.address'));

        // New accounts start with email on while the default is enabled.
        $user = User::factory()->create(['staff_role' => 'warehouse']);
        $this->assertTrue(NotificationPreferences::enabled($user->refresh(), 'low_stock', NotificationPreferences::MAIL));
        $this->assertFalse(NotificationPreferences::enabled($this->admin->refresh(), 'low_stock', NotificationPreferences::MAIL));

        // Clearing a field falls back to the default.
        Livewire::test(SystemSettings::class)
            ->fillForm(['company_name' => '', 'polling_interval' => '30s'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Comora', app(AdminSettings::class)->companyName());
        $this->assertSame('30s', config('admin-notifications.polling_interval'));
    }

    public function test_invalid_values_are_rejected_with_vietnamese_messages(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->fillForm(['low_stock_threshold' => -1, 'polling_interval' => '5s', 'mail_from_address' => 'không-phải-email'])
            ->call('save')
            ->assertHasFormErrors(['low_stock_threshold' => 'min', 'polling_interval' => 'in', 'mail_from_address' => 'email'])
            ->assertSee('phải là địa chỉ email hợp lệ');

        $this->assertSame(0, DB::table('admin_settings')->count());
    }

    public function test_low_stock_threshold_setting_drives_low_stock_notifications(): void
    {
        Notification::fake();
        $warehouse = User::factory()->create(['staff_role' => 'warehouse', 'name' => 'Kho Cài đặt']);
        $product = $this->product(['stock_quantity' => 20]);
        $adjust = app(AdjustStock::class);

        app(AdminSettings::class)->save([AdminSettings::LOW_STOCK_THRESHOLD => 10]);
        $this->actingAs($warehouse);

        $adjust->adjust($product, ['quantity' => 12, 'reason' => 'Kiểm kê'], $warehouse);
        Notification::assertNotSentTo($this->admin, LowStock::class);

        $adjust->adjust($product, ['quantity' => 9, 'reason' => 'Kiểm kê'], $warehouse);
        Notification::assertSentTo($this->admin, LowStock::class, fn (LowStock $notification): bool => $notification->quantity === 9
            && $notification->threshold === 10);
    }

    public function test_test_mail_action_queues_a_mail_to_the_current_user(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        app(AdminSettings::class)->save([
            AdminSettings::MAIL_FROM_ADDRESS => 'gui@comora.test',
            AdminSettings::MAIL_FROM_NAME => 'Comora Gửi',
            AdminSettings::COMPANY_NAME => 'Công ty Comora',
            AdminSettings::COMPANY_TAX_CODE => '0399999999',
        ]);

        Livewire::test(SystemSettings::class)
            ->callAction('sendTestMail')
            ->assertNotified('Đã xếp email thử vào hàng đợi');

        $this->assertContains(ShouldQueue::class, class_implements(TestMail::class));
        Notification::assertSentTo($this->admin, TestMail::class, function (TestMail $notification, array $channels): bool {
            $mail = $notification->toMail($this->admin);
            $html = (string) $mail->render();

            return $channels === ['mail']
                && $notification->locale === 'vi'
                && $mail->from === ['gui@comora.test', 'Comora Gửi']
                && $mail->subject === 'Email thử từ trang quản trị'
                && str_contains($html, 'Trân trọng,')
                && str_contains($html, 'Mã số thuế: 0399999999');
        });
    }

    public function test_vietnamese_translations_cover_laravel_and_filament_strings(): void
    {
        app()->setLocale('vi');

        $validator = Validator::make(['email' => 'sai'], ['email' => ['required', 'email']]);
        $this->assertSame('Trường email phải là địa chỉ email hợp lệ.', $validator->errors()->first('email'));

        $this->assertSame('Thông tin đăng nhập không chính xác.', __('auth.failed'));
        $this->assertSame('Xin chào!', __('Hello!'));
        $this->assertSame('Trân trọng,', __('Regards,'));
        // Filament's bundled Vietnamese file is kept; only missing keys are added.
        $this->assertSame('(bắt buộc)', __('filament::components/required-mark.label'));
        $this->assertSame('Đang tải...', __('filament-tables::table.loading'));
        $this->assertNotSame('filament-tables::table.empty.heading', __('filament-tables::table.empty.heading'));
    }

    private function product(array $attributes = []): Product
    {
        $id = (string) Str::ulid();
        $category = Category::create(['name' => 'Danh mục '.$id, 'slug' => 'settings-'.strtolower($id)]);

        return Product::create($attributes + ['category_id' => $category->id, 'slug' => 'settings-part-'.strtolower($id), 'name' => 'Mặt hàng '.$id]);
    }
}
