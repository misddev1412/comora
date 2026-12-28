<?php

namespace Tests\Feature;

use App\Filament\Pages\Inventory;
use App\Inventory\StockSheet;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\AdminTestCase;
use ZipArchive;

class StockSheetTest extends AdminTestCase
{
    use DatabaseTransactions;

    private const HEADER = ['Mã', 'SKU', 'Tồn hiện tại', 'Tồn mới'];

    private User $user;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['staff_role' => 'warehouse']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
        parent::tearDown();
    }

    public function test_page_exports_the_filtered_items_and_imports_the_filled_file(): void
    {
        $prefix = 'Excel '.Str::ulid();
        $simple = $this->product(['name' => $prefix.' A', 'stock_quantity' => 8, 'sku' => '=1+1']);
        $configurable = $this->product(['name' => $prefix.' B', 'variants_enabled' => true]);
        $variant = $configurable->variants()->create(['name' => '80 mm', 'sku' => '00'.random_int(100000, 999999)]);
        $this->product(['name' => 'Ngoài bộ lọc']);

        $download = Livewire::test(Inventory::class)->searchTable($prefix)->callAction('exportStock')
            ->assertFileDownloaded()->effects['download'];
        $this->assertMatchesRegularExpression('/^ton-kho-\d{8}-\d{6}\.xlsx$/', $download['name']);
        $path = $this->path();
        file_put_contents($path, base64_decode($download['content']));
        $rows = $this->rows($path);
        $this->assertSame([
            ['Mã', 'SKU', 'Sản phẩm', 'Biến thể', 'Danh mục', 'Tồn hiện tại', 'Tồn mới'],
            ['p'.$simple->id, '=1+1', $prefix.' A', '', 'Danh mục Excel', 8, ''],
            ['v'.$variant->id, $variant->sku, $prefix.' B', '80 mm', 'Danh mục Excel', '', ''],
        ], $rows);

        $rows[1][6] = 120;
        $rows[2][6] = 0;
        $upload = UploadedFile::fake()->createWithContent('kiem-ke.xlsx', file_get_contents($this->sheet($rows)));
        Livewire::test(Inventory::class)->callAction('importStock', ['file' => $upload])
            ->assertHasNoActionErrors()->assertNotified('Đã cập nhật tồn kho của 2 mặt hàng');
        $this->assertSame([120, 0], [$simple->fresh()->stock_quantity, $variant->fresh()->stock_quantity]);
        $this->assertSame(
            [[8, 120, 'Nhập từ Excel: kiem-ke.xlsx', $this->user->id]],
            StockAdjustment::where('product_id', $simple->id)->get()->map(fn ($entry) => [$entry->quantity_before, $entry->quantity_after, $entry->reason, $entry->actor_id])->all(),
        );

        // The same file again is out of date: stock is no longer 8.
        Livewire::test(Inventory::class)->callAction('importStock', ['file' => $upload])->assertHasActionErrors(['file']);
        $this->assertSame(120, $simple->fresh()->stock_quantity);
    }

    public function test_blank_and_unchanged_rows_are_skipped_and_sku_only_files_work(): void
    {
        [$a, $b, $c] = [$this->product(['stock_quantity' => 5]), $this->product(['stock_quantity' => 6]), $this->product(['stock_quantity' => 7])];

        $this->assertSame(1, $this->import([['SKU', 'Tồn mới'], [$a->sku, 9.0], [$b->sku, 6], [$c->sku, '']]));
        $this->assertSame([9, 6, 7], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity, $c->fresh()->stock_quantity]);
    }

    public function test_formulas_count_only_with_a_saved_result(): void
    {
        $product = $this->product(['stock_quantity' => 5]);
        $rows = [['SKU', 'Tồn mới'], [$product->sku, new FormulaCell('=5*4', null)]];

        foreach (['', '<v>0</v>', '<v>1.5</v>'] as $result) {
            $this->assertRejected('Dòng 2: tồn mới phải là số nguyên', $rows, $result);
        }
        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertSame(1, $this->import($rows, '<v>20</v>'));
        $this->assertSame(20, $product->fresh()->stock_quantity);
    }

    public function test_one_bad_row_saves_nothing_and_errors_name_the_row(): void
    {
        $good = $this->product(['stock_quantity' => 5]);
        $stale = $this->product(['stock_quantity' => 3]);
        $uncounted = $this->product();
        $goodRow = ['p'.$good->id, $good->sku, 5, 50];

        foreach ([
            [['p'.$stale->id, '', 9, 4], 'Dòng 3: Tồn kho đã đổi từ 9 thành 3.'],
            [['p'.$uncounted->id, '', 2, 4], 'Dòng 3: Tồn kho đã đổi từ 2 thành chưa kiểm kê.'],
            [['p'.$stale->id, '', 3, -1], 'Dòng 3: tồn mới phải là số nguyên'],
            [['p'.$stale->id, '', 3, 1.5], 'Dòng 3: tồn mới phải là số nguyên'],
            [['p'.$stale->id, '', 3, '1.000'], 'Dòng 3: tồn mới phải là số nguyên'],
            [['p'.$stale->id, '', 3, 2147483648], 'Dòng 3: tồn mới phải là số nguyên'],
            [['p999999999', '', 3, 4], 'Dòng 3: không tìm thấy “p999999999”'],
            [['', 'khong-co', 3, 4], 'Dòng 3: không tìm thấy “khong-co”'],
            [['', '', 3, 4], 'Dòng 3: thiếu mã và SKU'],
            [$goodRow, 'Dòng 3: mặt hàng bị lặp với dòng 2'],
        ] as [$row, $message]) {
            $this->assertRejected($message, [self::HEADER, $goodRow, $row]);
        }
        $this->assertSame([5, 3, null], [$good->fresh()->stock_quantity, $stale->fresh()->stock_quantity, $uncounted->fresh()->stock_quantity]);
        $this->assertSame(0, StockAdjustment::whereIn('product_id', [$good->id, $stale->id, $uncounted->id])->count());
    }

    public function test_files_without_usable_rows_are_rejected(): void
    {
        $this->assertRejected('Dòng đầu phải có cột “Tồn mới”', [['Tên', 'Số'], ['a', 1]]);
        $this->assertRejected('Chưa có số nào', [self::HEADER, ['p1', '', 1, '']]);
        $path = $this->path();
        file_put_contents($path, 'not a spreadsheet');
        try {
            app(StockSheet::class)->import($path, 'Thử', $this->user);
            $this->fail('Expected the file to be rejected');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Không đọc được file', $exception->getMessage());
        }
    }

    private function assertRejected(string $message, array $rows, string $formulaResult = ''): void
    {
        try {
            $this->import($rows, $formulaResult);
            $this->fail('Expected: '.$message);
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
            $this->assertStringContainsString('Chưa có thay đổi nào được lưu.', $exception->getMessage());
        }
    }

    public function test_errors_name_the_excel_row_when_the_file_has_blank_rows(): void
    {
        $product = $this->product(['stock_quantity' => 3]);
        $valid = ['p'.$product->id, $product->sku, 3, 9];

        try {
            $this->import([[], self::HEADER, [], $valid, [], [], ['', 'KHONG-CO-'.Str::ulid(), '', 5]]);
            $this->fail('The file was accepted.');
        } catch (ValidationException $exception) {
            $this->assertStringStartsWith('Dòng 7: không tìm thấy', $exception->getMessage());
        }
        $this->assertSame(3, $product->fresh()->stock_quantity);

        $this->assertSame(1, $this->import([[], self::HEADER, [], $valid]));
        $this->assertSame(9, $product->fresh()->stock_quantity);
    }

    private function import(array $rows, string $formulaResult = ''): int
    {
        $path = $this->sheet($rows);
        if ($formulaResult !== '') {
            // The writer leaves out the result that Excel saves next to a formula.
            $zip = new ZipArchive;
            $zip->open($path);
            $zip->addFromString($name = 'xl/worksheets/sheet1.xml', str_replace('</f>', '</f>'.$formulaResult, $zip->getFromName($name)));
            $zip->close();
        }

        return app(StockSheet::class)->import($path, 'Thử', $this->user);
    }

    private function sheet(array $rows): string
    {
        $writer = new Writer;
        $writer->openToFile($path = $this->path());
        foreach ($rows as $row) {
            $sheetRow = Row::fromValues(array_map(fn ($value) => $value instanceof FormulaCell ? null : $value, $row));
            foreach ($row as $index => $value) {
                if ($value instanceof FormulaCell) {
                    $sheetRow->setCellAtIndex($value, $index);
                }
            }
            $writer->addRow($sheetRow);
        }
        $writer->close();

        return $path;
    }

    private function rows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = array_map(fn (Row $row) => array_pad($row->toArray(), 7, ''), iterator_to_array($sheet->getRowIterator(), false));
            break;
        }
        $reader->close();

        return $rows;
    }

    private function path(): string
    {
        return $this->files[] = tempnam(sys_get_temp_dir(), 'sheet-test');
    }

    private function product(array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'excel-test'], ['name' => 'Danh mục Excel']);

        return Product::create([
            'category_id' => $category->id, 'name' => 'Sản phẩm Excel', 'slug' => 'excel-'.Str::lower(Str::ulid()),
            'sku' => 'XLS-'.Str::ulid(), ...$attributes,
        ]);
    }
}
