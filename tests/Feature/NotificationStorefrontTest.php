<?php

namespace Tests\Feature;

use App\Models\QuoteRequest;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationStorefrontTest extends TestCase
{
    use DatabaseTransactions;

    public function createApplication()
    {
        $previous = $_SERVER['APP_SURFACE'] ?? null;
        $_SERVER['APP_SURFACE'] = 'app';

        try {
            return parent::createApplication();
        } finally {
            if ($previous === null) {
                unset($_SERVER['APP_SURFACE']);
            } else {
                $_SERVER['APP_SURFACE'] = $previous;
            }
        }
    }

    public function test_quote_requests_from_the_storefront_surface_reach_the_admin_bell(): void
    {
        $this->assertSame('app', config('app.surface'));
        $this->assertArrayNotHasKey('admin', Filament::getPanels());
        $sales = User::factory()->create(['staff_role' => 'sales']);

        $quote = DB::transaction(fn (): QuoteRequest => QuoteRequest::create([
            'reference' => (string) Str::ulid(), 'customer_name' => 'Khách cửa hàng', 'phone' => '0900000003', 'topic' => 'sales',
        ]));

        $data = $sales->notifications()->sole()->data;
        $this->assertSame('filament', $data['format']);
        $this->assertSame('Yêu cầu báo giá mới từ Khách cửa hàng', $data['title']);
        $this->assertSame('/quote-requests?'.http_build_query(['search' => $quote->reference, 'tableAction' => 'edit', 'tableActionRecord' => $quote->id]), $data['actions'][0]['url']);
    }
}
