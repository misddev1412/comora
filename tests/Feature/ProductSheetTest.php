<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Import\ProductSheet;
use App\Import\SheetImages;
use App\Media\MediaStorage;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Tests\AdminTestCase;
use ZipArchive;

class ProductSheetTest extends AdminTestCase
{
    use DatabaseTransactions;

    private const HEADER = ['Ảnh', 'Tên sản phẩm', 'SKU', 'Danh mục', 'Giá bán', 'Tồn kho', 'Hiển thị', 'Thương hiệu', 'Mô tả', 'Ảnh 2'];

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private User $user;

    private Category $category;

    private string $prefix;

    /** @var list<string> */
    private array $files = [];

    /** @var list<string> Contents of the uploaded pictures. */
    private array $uploads = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['staff_role' => 'warehouse']);
        $this->actingAs($this->user);
        $this->prefix = 'NK-'.Str::ulid();
        $parent = Category::create(['name' => 'Cha '.$this->prefix, 'slug' => Str::lower($this->prefix).'-cha']);
        $this->category = Category::create(['name' => 'Con '.$this->prefix, 'slug' => Str::lower($this->prefix).'-con', 'parent_id' => $parent->id]);
        config([
            'filesystems.disks.s3.key' => 'test',
            'filesystems.disks.s3.secret' => 'test',
            'filesystems.disks.s3.bucket' => 'test',
            'filesystems.disks.s3.endpoint' => 'https://s3.example.test',
            'filesystems.disks.s3.url' => 'https://media.example.test',
        ]);
        $this->fakeStorage();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
        parent::tearDown();
    }

    public function test_page_offers_a_template_and_creates_products_with_links(): void
    {
        $brand = Brand::create(['name' => 'Hãng '.$this->prefix]);
        $page = Livewire::test(ManageProducts::class)->mountAction('importProducts')
            ->callAction(TestAction::make('downloadTemplate')->schemaComponent('file'));
        $path = $this->path();
        file_put_contents($path, base64_decode($page->effects['download']['content']));
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertSame(ProductSheet::MAX_ROWS + 3, substr_count($zip->getFromName('xl/worksheets/sheet1.xml'), 'ht="75" customHeight="1"'));
        $zip->close();
        // Example rows and pictures are never imported.
        $this->assertStringContainsString('File chưa có sản phẩm nào.', $this->error($path));
        $sheets = $this->sheets($path);
        $this->assertSame(['Sản phẩm', 'Hướng dẫn', 'Danh sách'], array_keys($sheets));
        $this->assertContains('Cha '.$this->prefix.' › '.$this->category->name, array_column($sheets['Danh sách'], 0));

        $rows = [$sheets['Sản phẩm'][0], array_fill(0, 13, null)];
        $rows[1] = ["https://cdn.example.test/a.jpg\nhttps://cdn.example.test/b.jpg", null, null, 'Lọc dầu', $this->prefix, mb_strtoupper($this->category->name).'; Cha '.$this->prefix,
            $brand->name, '1.500.000', null, 12, 'Ngắn', "Dòng <1>\nDòng 2\n\nĐoạn 2", 'Có'];
        $upload = UploadedFile::fake()->createWithContent('sp.xlsx', file_get_contents($this->sheet($rows)));
        $total = Product::count();
        $page = Livewire::test(ManageProducts::class)->callAction('importProducts', ['file' => $upload])
            ->assertHasNoActionErrors()->assertNotified('Đã thêm 1 sản phẩm');
        $this->assertMatchesRegularExpression('~Tất cả\s*</span>.*?fi-badge.*?>\s*'.($total + 1).'\s*<~su', $page->html());

        $product = Product::where('sku', $this->prefix)->sole();
        $this->assertSame(
            ['Lọc dầu', $this->category->id, $brand->id, 1500000, null, 12, true, 'https://cdn.example.test/a.jpg', ['https://cdn.example.test/b.jpg'], '<p>Dòng &lt;1&gt;<br>Dòng 2</p><p>Đoạn 2</p>'],
            [$product->name, $product->category_id, $product->brand_id, $product->price_vnd, $product->compare_at_price_vnd, $product->stock_quantity, $product->is_published, $product->image_path, $product->gallery, $product->description_html],
        );
        $this->assertSame([$this->category->parent_id], $product->additionalCategories()->pluck('categories.id')->all());
        $this->assertSame([], $this->uploads);
    }

    public function test_floating_pictures_follow_the_row_under_their_middle_even_after_blank_rows(): void
    {
        $path = $this->sheet([self::HEADER, $this->row('A'), [], $this->row('B')]);
        // Rows are 15 pt (190500 EMU). The second picture starts in blank row 3 but lies mostly on row 4.
        $anchor = fn (int $column, int $from, int $fromOffset, int $to, int $toOffset, string $id): string => "<x:twoCellAnchor><x:from><x:col>{$column}</x:col><x:colOff>0</x:colOff><x:row>{$from}</x:row><x:rowOff>{$fromOffset}</x:rowOff></x:from>"
            ."<x:to><x:col>1</x:col><x:colOff>0</x:colOff><x:row>{$to}</x:row><x:rowOff>{$toOffset}</x:rowOff></x:to><x:pic><x:blipFill><a:blip r:embed=\"{$id}\"/></x:blipFill></x:pic></x:twoCellAnchor>";
        $this->patchSheet($path, [
            'xl/drawings/drawing1.xml' => '<x:wsDr xmlns:x="urn:x" xmlns:a="urn:a" xmlns:r="'.self::REL.'">'
                .$anchor(9, 1, 0, 1, 190000, 'rId2').$anchor(0, 1, 0, 1, 190000, 'rId1').$anchor(0, 2, 180000, 3, 190000, 'rId2').'</x:wsDr>',
            'xl/drawings/_rels/drawing1.xml.rels' => $this->rels(['rId1' => '../media/image1.gif', 'rId2' => '../media/image2.gif']),
            'xl/worksheets/_rels/sheet1.xml.rels' => $this->rels(['rId9' => '../drawings/drawing1.xml']),
            'xl/media/image1.gif' => $this->gif('1'),
            'xl/media/image2.gif' => $this->gif('2'),
        ], ['</worksheet>' => '<drawing xmlns:r="'.self::REL.'" r:id="rId9"/></worksheet>']);

        $this->assertSame(2, $this->import($path));
        // The shared picture is uploaded once.
        $this->assertCount(2, $this->uploads);
        $url = fn (string $id): string => 'https://media.example.test/images/products/'.md5($this->gif($id)).'.gif';
        $a = $this->product('A');
        $this->assertSame([$url('1'), [$url('2')]], [$a->image_path, $a->gallery]);
        $this->assertSame([$url('2'), []], [$this->product('B')->image_path, $this->product('B')->gallery]);
        $this->assertFalse($a->is_published);
    }

    public function test_picture_larger_than_its_cell_stays_with_the_row_it_was_inserted_in(): void
    {
        // 3,000,000 EMU covers about 15 rows.
        $this->assertSame(2, $this->import($this->pictureSheet([$this->gif('1'), $this->gif('2')], 3_000_000)));
        $this->assertStringContainsString(md5($this->gif('1')), $this->product('P0')->image_path);
        $this->assertStringContainsString(md5($this->gif('2')), $this->product('P1')->image_path);
    }

    public function test_template_examples_are_skipped_but_reused_ones_are_reported(): void
    {
        app(ProductSheet::class)->writeTemplate($path = $this->path());
        $this->assertSame([2 => 1, 3 => 2], array_map(count(...), (new SheetImages($path))->byRow()));
        // Excel repairs or refuses a file with a dangling link or the drawing after the comments.
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        preg_match_all('~r:id="([^"]+)"~', $xml, $used);
        preg_match_all('~ Id="([^"]+)"~', $zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels'), $linked);
        $zip->close();
        $this->assertSame([], array_diff($used[1], $linked[1]));
        $this->assertMatchesRegularExpression('~<drawing [^>]+/>(<legacyDrawing [^>]+/>)?</worksheet>$~', trim($xml));

        $fill = function (array $cells) use ($path): string {
            $copy = $this->path();
            copy($path, $copy);
            $patterns = [];
            foreach ($cells as $cell => $value) {
                $patterns['~<c r="'.$cell.'"( s="\d+")?[^>]*?(/>|>.*?</c>)~'] = '<c r="'.$cell.'" t="inlineStr"><is><t>'.$value.'</t></is></c>';
            }
            $this->patchSheet($copy, [], $patterns);

            return $copy;
        };

        $product = ['D5' => 'Thật', 'E5' => $this->prefix, 'F5' => $this->category->name];
        $this->assertSame(1, $this->import($fill($product)));
        $this->assertSame('Thật', Product::where('sku', $this->prefix)->sole()->name);
        $this->assertSame(0, Product::where('sku', 'like', 'MAU-0%')->count());
        $this->assertSame([], $this->uploads);

        $message = $this->error($fill(['D2' => 'Thật', 'E2' => $this->prefix.'-2', 'F2' => $this->category->name, 'E3' => $this->prefix.'-3', 'F3' => $this->category->name]));
        $this->assertStringContainsString('Dòng 2: ảnh vẫn là ảnh mẫu', $message);
        $this->assertStringContainsString('Dòng 3: tên hoặc SKU vẫn là của dòng mẫu', $message);
    }

    public function test_pictures_placed_in_a_cell_by_excel_and_wps_are_read(): void
    {
        $path = $this->sheet([self::HEADER, ['EXCEL', ...array_slice($this->row('A'), 1)], ['WPS', ...array_slice($this->row('B'), 1)]]);
        $this->patchSheet($path, [
            'xl/metadata.xml' => '<metadata><metadataTypes><metadataType name="XLDAPR"/><metadataType name="XLRICHVALUE"/></metadataTypes>'
                .'<futureMetadata name="XLRICHVALUE"><bk><extLst><ext><rvb i="1"/></ext></extLst></bk></futureMetadata>'
                .'<valueMetadata><bk><rc t="2" v="0"/></bk></valueMetadata></metadata>',
            'xl/richData/rdrichvaluestructure.xml' => '<rvStructures><s t="_error"><k n="errorType"/></s><s t="_localImage"><k n="CalcOrigin"/><k n="_rvRel:LocalImageIdentifier"/></s></rvStructures>',
            'xl/richData/rdrichvalue.xml' => '<rvData><rv s="0"><v>8</v></rv><rv s="1"><v>5</v><v>0</v></rv></rvData>',
            'xl/richData/richValueRel.xml' => '<richValueRels xmlns:r="'.self::REL.'"><rel r:id="rId1"/></richValueRels>',
            'xl/richData/_rels/richValueRel.xml.rels' => $this->rels(['rId1' => '../media/image1.gif']),
            'xl/cellimages.xml' => '<etc:cellImages xmlns:etc="urn:e" xmlns:x="urn:x" xmlns:a="urn:a" xmlns:r="'.self::REL.'"><etc:cellImage><x:pic><x:nvPicPr><x:cNvPr id="2" name="ID_AB12"/></x:nvPicPr><x:blipFill><a:blip r:embed="rId1"/></x:blipFill></x:pic></etc:cellImage></etc:cellImages>',
            'xl/_rels/cellimages.xml.rels' => $this->rels(['rId1' => 'media/image2.gif']),
            'xl/media/image1.gif' => $this->gif('1'),
            'xl/media/image2.gif' => $this->gif('2'),
        ], [
            '~<c r="A2"[^>]*>.*?</c>~' => '<c r="A2" t="e" vm="1"><v>#VALUE!</v></c>',
            '~<c r="A3"[^>]*>.*?</c>~' => '<c r="A3" t="str"><f>_xlfn.DISPIMG("ID_AB12",1)</f><v>=DISPIMG("ID_AB12",1)</v></c>',
        ]);

        $this->assertSame(2, $this->import($path));
        $this->assertStringContainsString(md5($this->gif('1')), $this->product('A')->image_path);
        $this->assertStringContainsString(md5($this->gif('2')), $this->product('B')->image_path);
    }

    public function test_invalid_rows_reject_the_whole_file(): void
    {
        Product::create(['category_id' => $this->category->id, 'name' => 'Cũ', 'slug' => Str::lower($this->prefix), 'sku' => $this->prefix.'-CU']);
        $row = fn (string $sku, array $changes): array => array_replace($this->row($sku), $changes);
        $message = $this->error($this->sheet([
            self::HEADER, $this->row('A'), [], $row('CU', []), $row('A', [1 => null]), $row('C', [3 => 'Không có', 7 => 'Lạ']),
            $row('D', [4 => 1.5, 5 => -1, 6 => 'maybe']), $row('E', [0 => 'http://example.test/a.jpg']),
        ]));

        foreach (['Dòng 4: SKU “'.$this->prefix.'-CU” đã có', 'Dòng 5: thiếu Tên sản phẩm; SKU “'.$this->prefix.'-A” bị lặp với dòng 2',
            'Dòng 6: không có danh mục “Không có”; không có thương hiệu “Lạ”', 'Dòng 7: giá bán phải là số nguyên từ 0; tồn kho phải là số nguyên từ 0; cột “Hiển thị”',
            'Dòng 8: link ảnh', 'Có 5 lỗi, chưa có sản phẩm nào được tạo.'] as $expected) {
            $this->assertStringContainsString($expected, $message);
        }
        $this->assertSame(1, Product::where('sku', 'like', $this->prefix.'%')->count());
    }

    public function test_page_lists_every_invalid_row_on_its_own_line(): void
    {
        $rows = array_map(fn (int $index): array => array_replace($this->row('R'.$index), [4 => 'abc']), range(1, 15));
        $upload = UploadedFile::fake()->createWithContent('sp.xlsx', file_get_contents($this->sheet([self::HEADER, ...$rows])));
        $page = Livewire::test(ManageProducts::class)->callAction('importProducts', ['file' => $upload])->assertHasActionErrors(['file']);

        $messages = $page->errors()->get('mountedActions.0.data.file');
        $this->assertCount(16, $messages);
        $this->assertStringStartsWith('Có 15 lỗi', $messages[0]);
        $html = implode('', $page->effects['partials'] ?? []).$page->html();
        foreach (range(2, 16) as $line) {
            $this->assertStringStartsWith("Dòng {$line}: giá bán phải là số nguyên", $messages[$line - 1]);
            $this->assertMatchesRegularExpression("~<li[^>]*>\\s*Dòng {$line}: giá bán~u", $html);
        }
    }

    public function test_failed_upload_creates_nothing_and_removes_earlier_pictures(): void
    {
        Storage::fake('s3');
        $path = $this->pictureSheet([$this->gif('1'), $this->gif('FAIL')]);
        $this->assertStringContainsString('Dòng 3: không tải được ảnh', $this->error($path));
        $this->assertCount(1, $this->uploads);
        $this->assertSame(0, $this->user->mediaFiles()->count());
        $this->assertSame(0, Product::where('sku', 'like', $this->prefix.'%')->count());
    }

    public function test_unsupported_pictures_and_missing_media_permission_are_reported(): void
    {
        $this->assertStringContainsString('Dòng 3: ảnh phải là JPG', $this->error($this->pictureSheet([$this->gif('1'), 'not an image'])));

        config(['filesystems.disks.s3.key' => null]);
        $this->assertStringContainsString('Kho ảnh chưa được cấu hình', $this->error($this->pictureSheet([$this->gif('1'), $this->gif('2')])));
        $this->assertSame([], $this->uploads);
        $this->assertStringContainsString('Không đọc được file', $this->error($this->path()));
    }

    private function fakeStorage(): void
    {
        $storage = $this->createStub(MediaStorage::class);
        $storage->method('store')->willReturnCallback(function (UploadedFile $file, User $owner, string $directory): MediaFile {
            $this->assertTrue($file->isValid());
            $contents = $file->getContent();
            if (str_contains($contents, 'FAIL')) {
                throw new RuntimeException('Storage unavailable');
            }
            $this->uploads[] = $contents;

            return $owner->mediaFiles()->create([
                'object_key' => "images/{$directory}/".md5($contents).'.gif', 'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'is_public' => true,
            ]);
        });
        $this->instance(MediaStorage::class, $storage);
    }

    private function import(string $path): int
    {
        return app(ProductSheet::class)->import($path, $this->user);
    }

    private function error(string $path): string
    {
        try {
            $this->import($path);
        } catch (ValidationException $exception) {
            return implode(' ', $exception->errors()['file']);
        }

        $this->fail('The file was accepted.');
    }

    private function row(string $sku): array
    {
        return [null, 'Sản phẩm '.$sku, $this->prefix.'-'.$sku, $this->category->name, 1000, 5, null, null, null, null];
    }

    /** One product per picture, each floating over its own row. */
    private function pictureSheet(array $pictures, int $height = 100_000): string
    {
        $path = $this->sheet([self::HEADER, ...array_map(fn (int $index): array => $this->row('P'.$index), array_keys($pictures))]);
        $anchors = '';
        $targets = [];
        $entries = [];
        foreach ($pictures as $index => $contents) {
            $row = $index + 1;
            $anchors .= "<x:oneCellAnchor><x:from><x:col>0</x:col><x:colOff>0</x:colOff><x:row>{$row}</x:row><x:rowOff>0</x:rowOff></x:from><x:ext cx=\"9\" cy=\"{$height}\"/><x:pic><a:blip r:embed=\"rId{$row}\"/></x:pic></x:oneCellAnchor>";
            $targets['rId'.$row] = "/xl/media/image{$row}.gif";
            $entries["xl/media/image{$row}.gif"] = $contents;
        }
        $this->patchSheet($path, [
            'xl/drawings/drawing1.xml' => '<x:wsDr xmlns:x="urn:x" xmlns:a="urn:a" xmlns:r="'.self::REL.'">'.$anchors.'</x:wsDr>',
            'xl/drawings/_rels/drawing1.xml.rels' => $this->rels($targets),
            'xl/worksheets/_rels/sheet1.xml.rels' => $this->rels(['rId9' => '../drawings/drawing1.xml']),
            ...$entries,
        ], ['</worksheet>' => '<drawing xmlns:r="'.self::REL.'" r:id="rId9"/></worksheet>']);

        return $path;
    }

    /**
     * @param  array<string, string>  $entries
     * @param  array<string, string>  $sheet  Replacements in the sheet XML; a key starting with ~ is a pattern.
     */
    private function patchSheet(string $path, array $entries, array $sheet): void
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        foreach ($sheet as $search => $replacement) {
            $xml = $search[0] === '~' ? preg_replace($search, $replacement, $xml, 1, $count) : str_replace($search, $replacement, $xml, $count);
            $this->assertSame(1, $count);
        }
        foreach (['xl/worksheets/sheet1.xml' => $xml, ...$entries] as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
    }

    private function rels(array $targets): string
    {
        return '<Relationships>'.implode('', array_map(
            fn (string $id, string $target): string => "<Relationship Id=\"{$id}\" Target=\"{$target}\"/>", array_keys($targets), $targets,
        )).'</Relationships>';
    }

    private function gif(string $id): string
    {
        return base64_decode('R0lGODlhAQABAPAAAAAAAAAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==').$id;
    }

    private function product(string $sku): Product
    {
        return Product::where('sku', $this->prefix.'-'.$sku)->sole();
    }

    private function sheet(array $rows): string
    {
        $writer = new Writer;
        $writer->openToFile($path = $this->path());
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return $path;
    }

    private function sheets(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }

    private function path(): string
    {
        return $this->files[] = tempnam(sys_get_temp_dir(), 'product-sheet-test');
    }
}
