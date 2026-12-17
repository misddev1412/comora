<?php

namespace Tests\Feature\E2E\Tier1;

use App\Filament\Pages\AdminThemeBuilder;
use App\Filament\Pages\ManageStorefrontMenus;
use App\Filament\Pages\StorefrontAppearance;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\ArticleResource\Pages\CreateArticle;
use App\Filament\Resources\ArticleResource\Pages\EditArticle;
use App\Filament\Resources\ArticleResource\Pages\ManageArticles;
use App\Filament\Resources\MediaFileResource;
use App\Filament\Resources\MediaFileResource\Pages\ListMediaFiles;
use App\Models\Article;
use App\Models\StorefrontMenu;
use App\Models\StorefrontSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\AdminTestCase;
use Tests\Feature\E2E\Concerns\E2EDataHelpers;

class ContentMediaSettingsE2ETest extends AdminTestCase
{
    use DatabaseTransactions;
    use E2EDataHelpers;

    public function test_article_can_be_created_and_edited_through_admin_pages(): void
    {
        $this->actingAsAdmin();
        $slug = $this->uniqueSlug('bao-tri-xe-nang');

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'title' => 'Quy trình bảo dưỡng xe nâng điện',
                'slug' => $slug,
                'summary' => 'Tóm tắt quy trình kiểm tra bình ắc quy.',
                'body' => '<p>Kiểm tra mức nước cất và cực bình định kỳ hàng tuần.</p>',
                'published_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::where('slug', $slug)->sole();
        $this->assertSame('Đã xuất bản', $article->publicationStatus());

        Livewire::test(EditArticle::class, ['record' => $article->id])
            ->fillForm([
                'title' => 'Quy trình bảo dưỡng xe nâng điện 2026',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Quy trình bảo dưỡng xe nâng điện 2026', $article->fresh()->title);
    }

    public function test_article_status_tabs_separate_published_scheduled_and_draft_records(): void
    {
        $this->actingAsAdmin();
        $published = $this->createArticle(['published_at' => now()->subHour()]);
        $scheduled = $this->createArticle(['published_at' => now()->addDays(2)]);
        $draft = $this->createArticle(['published_at' => null]);

        Livewire::test(ManageArticles::class)
            ->set('activeTab', 'published')
            ->assertCanSeeTableRecords([$published])
            ->assertCanNotSeeTableRecords([$scheduled, $draft])
            ->set('activeTab', 'scheduled')
            ->assertCanSeeTableRecords([$scheduled])
            ->assertCanNotSeeTableRecords([$published, $draft])
            ->set('activeTab', 'draft')
            ->assertCanSeeTableRecords([$draft])
            ->assertCanNotSeeTableRecords([$published, $scheduled]);
    }

    public function test_article_quick_publish_and_revert_to_draft_actions_update_published_at(): void
    {
        $this->actingAsAdmin();
        $article = $this->createArticle(['published_at' => null]);

        Livewire::test(ManageArticles::class)
            ->callTableAction('publish', $article)
            ->assertHasNoTableActionErrors();

        $article->refresh();
        $this->assertNotNull($article->published_at);
        $this->assertTrue(Article::published()->whereKey($article->id)->exists());

        Livewire::test(ManageArticles::class)
            ->callTableAction('unpublish', $article)
            ->assertHasNoTableActionErrors();

        $article->refresh();
        $this->assertNull($article->published_at);
        $this->assertFalse(Article::published()->whereKey($article->id)->exists());
    }

    public function test_article_can_be_duplicated_with_unique_slug(): void
    {
        $this->actingAsAdmin();
        $original = $this->createArticle(['title' => 'Bài gốc nhân bản E2E']);
        $countBefore = Article::count();

        Livewire::test(ManageArticles::class)
            ->callTableAction('replicate', $original)
            ->assertHasNoTableActionErrors();

        $this->assertSame($countBefore + 1, Article::count());
        $replica = Article::where('id', '!=', $original->id)->latest('id')->firstOrFail();
        $this->assertNotSame($original->slug, $replica->slug);
    }

    public function test_article_can_be_deleted_and_bulk_published_unpublished_and_deleted(): void
    {
        $this->actingAsAdmin();
        $toDelete = $this->createArticle(['published_at' => null]);
        $draftA = $this->createArticle(['published_at' => null]);
        $draftB = $this->createArticle(['published_at' => null]);

        Livewire::test(ManageArticles::class)
            ->callTableAction('delete', $toDelete)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('articles', ['id' => $toDelete->id]);

        Livewire::test(ManageArticles::class)
            ->callTableBulkAction('publish', [$draftA, $draftB])
            ->assertHasNoTableBulkActionErrors();

        $this->assertNotNull($draftA->fresh()->published_at);
        $this->assertNotNull($draftB->fresh()->published_at);

        Livewire::test(ManageArticles::class)
            ->callTableBulkAction('unpublish', [$draftA, $draftB])
            ->assertHasNoTableBulkActionErrors();

        $this->assertNull($draftA->fresh()->published_at);
        $this->assertNull($draftB->fresh()->published_at);

        Livewire::test(ManageArticles::class)
            ->callTableBulkAction('delete', [$draftA, $draftB])
            ->assertHasNoTableBulkActionErrors();

        $this->assertDatabaseMissing('articles', ['id' => $draftA->id]);
        $this->assertDatabaseMissing('articles', ['id' => $draftB->id]);
    }

    public function test_article_global_search_matches_title_and_slug(): void
    {
        $this->actingAsAdmin();
        $slug = $this->uniqueSlug('article-global');
        $article = $this->createArticle([
            'title' => 'Kinh nghiệm chọn lốp đặc xe nâng GlobalE2E',
            'slug' => $slug,
        ]);

        $this->assertNotEmpty(ArticleResource::getGloballySearchableAttributes());
        $this->assertGreaterThanOrEqual(1, ArticleResource::getGlobalSearchResults($article->title)->count());
        $this->assertGreaterThanOrEqual(1, ArticleResource::getGlobalSearchResults($slug)->count());
    }

    public function test_media_library_lists_only_current_admins_owned_files(): void
    {
        $this->enableFakeS3Storage();
        $owner = $this->actingAsAdmin();
        $otherAdmin = $this->createAdminUser();

        $ownedFile = $this->createMediaFile($owner, ['original_name' => 'tep-cua-toi-e2e.png']);
        $otherFile = $this->createMediaFile($otherAdmin, ['original_name' => 'tep-nguoi-khac-e2e.png']);

        $this->get(MediaFileResource::getUrl('index'))
            ->assertOk()
            ->assertSee($ownedFile->original_name)
            ->assertDontSee($otherFile->original_name);

        Livewire::test(ListMediaFiles::class)
            ->assertCanSeeTableRecords([$ownedFile])
            ->assertCanNotSeeTableRecords([$otherFile]);
    }

    public function test_media_library_filters_by_visibility_and_mime_type(): void
    {
        $this->enableFakeS3Storage();
        $owner = $this->actingAsAdmin();

        $publicImage = $this->createMediaFile($owner, [
            'original_name' => 'cong-khai.png',
            'mime_type' => 'image/png',
            'is_public' => true,
        ]);
        $privatePdf = $this->createMediaFile($owner, [
            'original_name' => 'tai-lieu-rieng.pdf',
            'mime_type' => 'application/pdf',
            'is_public' => false,
        ]);

        Livewire::test(ListMediaFiles::class)
            ->filterTable('is_public', true)
            ->assertCanSeeTableRecords([$publicImage])
            ->assertCanNotSeeTableRecords([$privatePdf]);

        Livewire::test(ListMediaFiles::class)
            ->filterTable('mime_type', 'image')
            ->assertCanSeeTableRecords([$publicImage])
            ->assertCanNotSeeTableRecords([$privatePdf]);
    }

    public function test_media_library_deletes_owned_file_from_both_s3_and_database(): void
    {
        $this->enableFakeS3Storage();
        $owner = $this->actingAsAdmin();

        $media = $this->createMediaFile($owner, [
            'object_key' => 'uploads/e2e-delete-single.png',
            'is_public' => true,
        ]);
        Storage::disk('s3')->put($media->object_key, 'fake-image-bytes');
        Storage::disk('s3')->assertExists($media->object_key);

        Livewire::test(ListMediaFiles::class)
            ->callTableAction('delete', $media)
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('media_files', ['id' => $media->id]);
        Storage::disk('s3')->assertMissing($media->object_key);
    }

    public function test_media_library_bulk_delete_removes_selected_files_from_s3_and_database(): void
    {
        $this->enableFakeS3Storage();
        $owner = $this->actingAsAdmin();

        $mediaA = $this->createMediaFile($owner, ['object_key' => 'uploads/e2e-bulk-a.png']);
        $mediaB = $this->createMediaFile($owner, ['object_key' => 'uploads/e2e-bulk-b.png']);
        Storage::disk('s3')->put($mediaA->object_key, 'bytes-a');
        Storage::disk('s3')->put($mediaB->object_key, 'bytes-b');

        Livewire::test(ListMediaFiles::class)
            ->callTableBulkAction('delete', [$mediaA, $mediaB])
            ->assertHasNoTableBulkActionErrors();

        $this->assertDatabaseMissing('media_files', ['id' => $mediaA->id]);
        $this->assertDatabaseMissing('media_files', ['id' => $mediaB->id]);
        Storage::disk('s3')->assertMissing($mediaA->object_key);
        Storage::disk('s3')->assertMissing($mediaB->object_key);
    }

    public function test_media_file_policy_allows_owner_admin_to_view_and_delete(): void
    {
        $owner = $this->createAdminUser();
        $media = $this->createMediaFile($owner);

        $this->assertTrue(Gate::forUser($owner)->allows('view', $media));
        $this->assertTrue(Gate::forUser($owner)->allows('delete', $media));
    }

    public function test_manage_storefront_menus_loads_saves_and_resets_menus(): void
    {
        $this->actingAsAdmin();
        StorefrontMenu::updateOrCreate(
            ['theme' => 'classic'],
            ['items' => ['header' => [['label' => 'Liên hệ', 'link_type' => 'custom', 'url' => '/lien-he']]]],
        );

        $this->get(ManageStorefrontMenus::getUrl(['theme' => 'classic']))
            ->assertOk();

        $component = Livewire::withQueryParams(['theme' => 'classic', 'location' => 'header'])
            ->test(ManageStorefrontMenus::class)
            ->call('save')
            ->assertHasNoErrors();

        if (is_callable([$component->instance(), 'resetMenus'])) {
            $component->call('resetMenus')->assertHasNoErrors();
        } else {
            $component->callAction('resetMenus')->assertHasNoActionErrors();
        }

        $this->assertDatabaseMissing('storefront_menus', ['theme' => 'classic']);
    }

    public function test_storefront_appearance_loads_and_saves_theme_identity_and_cover_settings(): void
    {
        $this->actingAsAdmin();

        $this->get(StorefrontAppearance::getUrl(['theme' => 'forklift']))
            ->assertOk();

        Livewire::withQueryParams(['theme' => 'forklift'])
            ->test(StorefrontAppearance::class)
            ->fillForm([
                'name' => 'Comora Phụ Tùng Xe Nâng E2E',
                'hero_title' => 'Phụ tùng chính hãng giao nhanh',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->app->forgetScopedInstances();
        $setting = StorefrontSetting::query()->firstOrFail();
        $this->assertSame('Comora Phụ Tùng Xe Nâng E2E', $setting->options['themes']['forklift']['name'] ?? null);
        $this->assertSame('Phụ tùng chính hãng giao nhanh', $setting->options['themes']['forklift']['hero_title'] ?? null);
    }

    public function test_storefront_appearance_can_activate_alternate_theme(): void
    {
        $this->actingAsAdmin();
        StorefrontSetting::query()->updateOrCreate(['id' => 1], ['theme' => 'forklift', 'options' => []]);
        $this->app->forgetScopedInstances();

        $component = Livewire::withQueryParams(['theme' => 'classic'])
            ->test(StorefrontAppearance::class);

        if (is_callable([$component->instance(), 'activate'])) {
            $component->call('activate')->assertHasNoErrors();
        } else {
            $component->callAction('activate')->assertHasNoActionErrors();
        }

        $this->app->forgetScopedInstances();
        $this->assertSame('classic', StorefrontSetting::query()->value('theme'));
    }

    public function test_storefront_appearance_links_to_admin_theme_builder(): void
    {
        $this->actingAsAdmin();

        $this->get(StorefrontAppearance::getUrl())
            ->assertOk()
            ->assertSee(AdminThemeBuilder::getUrl(), false);
    }
}
