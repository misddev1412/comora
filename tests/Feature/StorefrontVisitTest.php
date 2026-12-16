<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

it('starts at zero and counts each browser once per Vietnam calendar day', function () {
    $this->travelTo(now('Asia/Ho_Chi_Minh')->setDate(2026, 12, 16)->setTime(23, 59));

    $this->get(route('home'))->assertOk()->assertSee('data-storefront-visit="total">0<', false);
    $this->get(route('home'))->assertOk();
    $this->assertDatabaseCount('storefront_visits', 0);

    $visitor = (string) Str::uuid();
    $agent = ['User-Agent' => 'Mozilla/5.0 Firefox/145.0'];
    $endpoint = route('storefront.visits.store');
    $this->postJson($endpoint, ['visitor' => $visitor], $agent)->assertOk()
        ->assertExactJson(['total' => 1, 'weekly' => 1, 'online' => 1]);
    $this->postJson($endpoint, ['visitor' => strtoupper($visitor)], $agent)->assertOk()->assertJsonPath('total', 1);
    $this->postJson($endpoint, ['visitor' => (string) Str::uuid()], $agent)->assertOk()->assertJsonPath('total', 2);

    $this->travel(2)->minutes();
    $this->postJson($endpoint, ['visitor' => $visitor], $agent)->assertOk()
        ->assertExactJson(['total' => 3, 'weekly' => 3, 'online' => 2]);
    expect(DB::table('storefront_visits')->where('day', '2026-12-17')->count())->toBe(1);
    $this->get(route('home'))->assertOk()->assertSee('data-storefront-visit="total">3<', false);

    $this->travel(6)->minutes();
    $this->getJson(route('storefront.visits.show'))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['total' => 3, 'weekly' => 3, 'online' => 0]);

    $this->travel(6)->days();
    $this->getJson(route('storefront.visits.show'))->assertOk()
        ->assertExactJson(['total' => 3, 'weekly' => 1, 'online' => 0]);
});

it('ignores crawlers and rejects invalid browser identifiers', function () {
    $endpoint = route('storefront.visits.store');
    $data = ['visitor' => (string) Str::uuid()];
    $this->postJson($endpoint, $data, ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertNoContent();
    $this->postJson($endpoint, $data, ['User-Agent' => 'Mozilla/5.0 HeadlessChrome/145.0'])->assertNoContent();
    $this->postJson($endpoint, $data, ['User-Agent' => 'curl/8.0'])->assertNoContent();
    $this->postJson($endpoint, ['visitor' => 'bad-id'], ['User-Agent' => 'Mozilla/5.0 Firefox/145.0'])
        ->assertUnprocessable()->assertJsonValidationErrors('visitor');
    $this->assertDatabaseCount('storefront_visits', 0);
    $this->assertDatabaseCount('storefront_active_visitors', 0);
});
