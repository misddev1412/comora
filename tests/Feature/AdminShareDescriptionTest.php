<?php

namespace Tests\Feature;

use App\Filament\Pages\StorefrontAppearance;
use App\Models\StorefrontSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\AdminTestCase;

class AdminShareDescriptionTest extends AdminTestCase
{
    use DatabaseTransactions;

    public function test_the_shared_link_description_can_be_changed(): void
    {
        StorefrontSetting::query()->delete();
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::withQueryParams(['theme' => 'forklift'])->test(StorefrontAppearance::class)
            ->assertSee('Mô tả khi chia sẻ link')
            ->fillForm(['share_description' => 'Mô tả link mới'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Mô tả link mới', StorefrontSetting::findOrFail(1)->options['themes']['forklift']['share_description']);
    }
}
