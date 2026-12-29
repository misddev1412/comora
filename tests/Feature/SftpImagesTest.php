<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Import\SftpImages;
use App\Media\ImageCompleteness;
use App\Media\MediaStorage;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\AdminTestCase;

class SftpImagesTest extends AdminTestCase
{
    use DatabaseTransactions;

    private const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xDA\x00\x02data\xFF\xD9";

    private User $owner;

    private Category $category;

    private string $root;

    private string $sku;

    private bool $storageFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::setDefaultDriver('array');
        $this->owner = User::factory()->create(['staff_role' => 'warehouse']);
        $this->sku = 'SFTP-'.Str::ulid();
        $this->category = Category::create(['name' => $this->sku, 'slug' => Str::lower($this->sku)]);
        $this->root = sys_get_temp_dir().'/'.$this->sku;
        foreach ([SftpImages::INBOX, SftpImages::FAILED, SftpImages::DONE] as $folder) {
            File::makeDirectory("{$this->root}/lan/{$folder}", recursive: true);
        }
        config(['sftp.root' => $this->root, 'filesystems.disks.s3.url' => 'https://media.example.test']);

        $storage = $this->createStub(MediaStorage::class);
        $storage->method('store')->willReturnCallback(function (UploadedFile $file, User $owner, string $directory): MediaFile {
            if ($this->storageFails) {
                throw new RuntimeException('Storage unavailable');
            }

            return $owner->mediaFiles()->create([
                'object_key' => "images/{$directory}/".$file->getClientOriginalName(), 'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'is_public' => true,
            ]);
        });
        $this->instance(MediaStorage::class, $storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_pictures_are_attached_in_order_once_their_upload_has_settled(): void
    {
        $product = $this->product($this->sku);
        $this->drop("{$this->sku}_10.jpg");
        $this->drop("{$this->sku}_2.jpg");
        $this->drop('thu-muc/'.Str::lower($this->sku).'.jpg');
        $this->drop('._'.$this->sku.'.jpg');

        $this->assertSame(['done' => 0, 'failed' => 0, 'waiting' => 3], $this->import());
        // One picture still growing holds back the others of the same product.
        file_put_contents($this->path("{$this->sku}_10.jpg"), 'x', FILE_APPEND);
        $this->assertSame(['done' => 0, 'failed' => 0, 'waiting' => 3], $this->import());
        $this->assertSame(['done' => 3, 'failed' => 0, 'waiting' => 0], $this->import());

        $product->refresh();
        $this->assertSame($this->url(Str::lower($this->sku).'.jpg'), $product->image_path);
        $this->assertSame([$this->url("{$this->sku}_2.jpg"), $this->url("{$this->sku}_10.jpg")], $product->gallery);
        $this->assertSame([], $this->names(SftpImages::FAILED));
        $this->assertCount(3, $this->names(SftpImages::DONE));
    }

    public function test_existing_pictures_are_kept_and_an_sku_may_end_like_a_picture_number(): void
    {
        $product = $this->product($this->sku, ['image_path' => '/catalog/1.webp', 'gallery' => ['/catalog/2.webp']]);
        $other = $this->product("{$this->sku}_2");
        $this->drop("{$this->sku}.jpg");
        $this->drop("{$this->sku}_2.jpg");

        $this->assertSame(2, $this->settle()['done']);
        $this->assertSame('/catalog/1.webp', $product->refresh()->image_path);
        $this->assertSame(['/catalog/2.webp', $this->url("{$this->sku}.jpg")], $product->gallery);
        $this->assertSame($this->url("{$this->sku}_2.jpg"), $other->refresh()->image_path);
        $this->assertNull($other->gallery);

        // The same picture again is reported, not attached twice.
        $this->drop("{$this->sku}.jpg");
        $this->assertSame(1, $this->settle()['failed']);
        $this->assertCount(2, $product->refresh()->gallery);
        $this->assertStringContainsString('đã có trong sản phẩm', $this->reason("{$this->sku}.jpg"));
    }

    public function test_problem_files_are_moved_with_a_reason(): void
    {
        $product = $this->product($this->sku, ['variants_enabled' => true]);
        $product->variants()->create(['sku' => "{$this->sku}-DO", 'options' => [], 'name' => 'Đỏ']);
        $this->product("{$this->sku}-Ab");
        $this->product("{$this->sku}-aB");
        $this->drop("{$this->sku}-LA.jpg");
        $this->drop("{$this->sku}-DO.jpg");
        $this->drop("{$this->sku}-ab.jpg");
        $this->drop("{$this->sku}_3.jpg", 'not a picture');
        $this->drop("{$this->sku}_4.jpg", self::JPEG.str_repeat('x', 5 * 1024 * 1024));
        symlink(base_path('composer.json'), $this->path("{$this->sku}_5.jpg"));

        $this->assertSame(['done' => 0, 'failed' => 5, 'waiting' => 0], $this->settle());
        $this->assertStringContainsString("Không có sản phẩm nào có SKU “{$this->sku}-LA”", $this->reason("{$this->sku}-LA.jpg"));
        $this->assertStringContainsString('SKU của biến thể', $this->reason("{$this->sku}-DO.jpg"));
        $this->assertStringContainsString('Có nhiều sản phẩm', $this->reason("{$this->sku}-ab.jpg"));
        $this->assertStringContainsString('File phải là ảnh', $this->reason("{$this->sku}_3.jpg"));
        $this->assertStringContainsString('lớn hơn 5 MB', $this->reason("{$this->sku}_4.jpg"));
        $this->assertTrue(is_link($this->path("{$this->sku}_5.jpg")));
        $this->assertNull($product->refresh()->image_path);
    }

    public function test_cut_off_picture_waits_before_it_is_rejected(): void
    {
        $this->product($this->sku);
        $this->drop("{$this->sku}.jpg", substr(self::JPEG, 0, -2));
        $this->assertSame(1, $this->settle()['waiting']);
        $this->travel(11)->minutes();
        $this->assertSame(1, $this->import()['failed']);
        $this->assertStringContainsString('chưa hết', $this->reason("{$this->sku}.jpg"));
    }

    public function test_storage_failure_keeps_pictures_for_the_next_run(): void
    {
        $product = $this->product($this->sku);
        $this->drop("{$this->sku}.jpg");
        $this->drop("{$this->sku}_2.jpg");
        $this->storageFails = true;
        $this->assertSame(['done' => 0, 'failed' => 0, 'waiting' => 2], $this->settle());
        $this->assertNull($product->refresh()->image_path);

        $this->storageFails = false;
        $this->assertSame(2, $this->import()['done']);
        $this->assertCount(1, $product->refresh()->gallery);
    }

    public function test_owner_without_permission_cannot_attach_pictures(): void
    {
        $product = $this->product($this->sku);
        foreach ([['is_active' => false], ['is_active' => true, 'staff_role' => null]] as $state) {
            $this->owner->forceFill($state)->save();
            $this->drop("{$this->sku}.jpg");
            $this->assertSame(1, $this->settle()['failed']);
        }
        $this->assertStringContainsString('không còn quyền', $this->reason("{$this->sku}.jpg"));
        $this->assertNull($product->refresh()->image_path);
    }

    public function test_processed_files_are_deleted_after_thirty_days(): void
    {
        foreach ([SftpImages::DONE, SftpImages::FAILED] as $folder) {
            touch("{$this->root}/lan/{$folder}/cu.jpg", now()->subDays(31)->getTimestamp());
            touch("{$this->root}/lan/{$folder}/moi.jpg", now()->subDays(29)->getTimestamp());
        }
        $this->import();
        $this->assertSame(['moi.jpg'], $this->names(SftpImages::DONE));
        $this->assertSame(['moi.jpg'], $this->names(SftpImages::FAILED));
    }

    public function test_an_open_product_form_keeps_pictures_attached_meanwhile(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $product = $this->product($this->sku, ['gallery' => ['/catalog/1.webp', '/catalog/2.webp']]);
        $form = Livewire::test(EditProduct::class, ['record' => $product->id]);

        $this->drop("{$this->sku}.jpg");
        $this->drop("{$this->sku}_3.jpg");
        $this->assertSame(2, $this->settle()['done']);

        $first = array_key_first($form->get('data.gallery'));
        $form->set('data.gallery', array_diff_key($form->get('data.gallery'), [$first => true]))
            ->set('data.name', 'Tên mới');
        // Saving twice must neither lose the new pictures nor bring back the removed one.
        foreach ([1, 2] as $save) {
            $form->call('save')->assertHasNoFormErrors();
            $product->refresh();
            $this->assertSame('Tên mới', $product->name);
            $this->assertSame($this->url("{$this->sku}.jpg"), $product->image_path);
            $this->assertSame(['/catalog/2.webp', $this->url("{$this->sku}_3.jpg")], $product->gallery);
        }
    }

    public function test_completeness_check_ignores_the_end_marker_of_an_embedded_thumbnail(): void
    {
        $thumbnail = "\xFF\xD8\xFF\xE1\x00\x06\xFF\xD9ab\xFF\xDA\x00\x02data";
        $avif = pack('N', 16).'ftypavif0000'.pack('N', 12).'mdat1234';
        $cases = [
            ['image/jpeg', $thumbnail, false], ['image/jpeg', $thumbnail."\xFF\xD9trailer", true],
            ['image/png', "\x89PNG....IEND\xAE\x42\x60\x82", true], ['image/png', "\x89PNG....", false],
            ['image/gif', 'GIF89a...;', true], ['image/gif', 'GIF89a...', false],
            ['image/webp', 'RIFF'.pack('V', 8).'WEBPdata', true], ['image/webp', 'RIFF'.pack('V', 9).'WEBPdata', false],
            ['image/avif', $avif, true], ['image/avif', substr($avif, 0, -1), false],
        ];
        foreach ($cases as $index => [$mime, $contents, $complete]) {
            $this->assertSame($complete, ImageCompleteness::check($contents, $mime), "Case {$index}");
        }
    }

    private function product(string $sku, array $attributes = []): Product
    {
        return Product::create(['name' => $sku, 'slug' => Str::lower(Str::random(20)), 'sku' => $sku, 'category_id' => $this->category->id, ...$attributes]);
    }

    private function drop(string $name, string $contents = self::JPEG): void
    {
        File::ensureDirectoryExists(dirname($this->path($name)));
        file_put_contents($this->path($name), $contents);
    }

    private function path(string $name): string
    {
        return "{$this->root}/lan/".SftpImages::INBOX.'/'.$name;
    }

    private function import(): array
    {
        return $this->app->make(SftpImages::class)->import('lan', $this->owner->email);
    }

    private function settle(): array
    {
        $this->import();

        return $this->import();
    }

    private function url(string $name): string
    {
        return "https://media.example.test/images/products/{$name}";
    }

    private function names(string $folder): array
    {
        return array_values(array_diff(scandir("{$this->root}/lan/{$folder}"), ['.', '..']));
    }

    private function reason(string $name): string
    {
        return file_get_contents("{$this->root}/lan/".SftpImages::FAILED."/{$name}.txt");
    }
}
