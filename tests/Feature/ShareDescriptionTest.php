<?php

use App\Models\StorefrontSetting;
use App\Storefront\Storefront;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

it('describes a shared home page link without changing the cover text', function () {
    StorefrontSetting::query()->delete();
    $this->get('/')->assertOk()
        ->assertSee('<meta property="og:description" content="'.Storefront::DEFAULT_SHARE_DESCRIPTION.'">', false)
        ->assertSee('Tra cứu phụ tùng theo mã hoặc liên hệ kỹ thuật viên để đối chiếu model xe.');
});

it('uses the saved description for a shared home page link', function () {
    StorefrontSetting::query()->delete();
    StorefrontSetting::create(['id' => 1, 'theme' => 'forklift', 'options' => ['themes' => ['forklift' => ['share_description' => 'Mô tả link mới']]]]);
    $this->get('/')->assertOk()->assertSee('<meta property="og:description" content="Mô tả link mới">', false);
});
