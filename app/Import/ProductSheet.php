<?php

namespace App\Import;

use App\Filament\Forms\ProductMediaField;
use App\Media\MediaStorage;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\User;
use App\Support\UniqueSlug;
use finfo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\BooleanCell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;

/** New products from an Excel file, with pictures inserted in the sheet or given as links. */
class ProductSheet
{
    public const MAX_ROWS = 500;

    public const MAX_IMAGES = 200;

    private const NAME = 'Tên sản phẩm';

    private const SKU = 'SKU';

    private const CATEGORY = 'Danh mục';

    private const BRAND = 'Thương hiệu';

    private const PRICE = 'Giá bán';

    private const COMPARE_PRICE = 'Giá niêm yết';

    private const STOCK = 'Tồn kho';

    private const SUMMARY = 'Tóm tắt';

    private const DESCRIPTION = 'Mô tả';

    private const PUBLISHED = 'Hiển thị';

    private const REQUIRED = [self::NAME, self::SKU, self::CATEGORY];

    /** Header => [column width, instructions]. */
    private const COLUMNS = [
        'Ảnh' => [18, 'Chọn ô rồi chèn ảnh (Insert › Pictures), kéo góc ảnh để thu nhỏ cho vừa ô như dòng mẫu. Ảnh to tràn sang dòng dưới vẫn nhận theo ô đặt góc trên bên trái. Excel 365 có thể đặt hẳn ảnh vào ô bằng Insert › Pictures › Place in Cell. Hoặc dán link https:// (mỗi dòng một link). Ảnh đầu tiên bên trái là ảnh đại diện. JPG, PNG, WebP, GIF, AVIF, tối đa 5 MB mỗi ảnh.'],
        'Ảnh 2' => [18, 'Ảnh phụ, không bắt buộc.'],
        'Ảnh 3' => [18, 'Ảnh phụ, không bắt buộc.'],
        self::NAME => [44, 'Bắt buộc.'],
        self::SKU => [20, 'Bắt buộc, không trùng với sản phẩm đã có.'],
        self::CATEGORY => [34, 'Bắt buộc. Chép đúng tên ở trang “Danh sách”. Nhiều danh mục cách nhau bằng dấu chấm phẩy (;), danh mục đầu là danh mục chính.'],
        self::BRAND => [20, 'Chép đúng tên ở trang “Danh sách”, hoặc để trống.'],
        self::PRICE => [16, 'Số nguyên đồng. Để trống để hiển thị “Liên hệ báo giá”.'],
        self::COMPARE_PRICE => [16, 'Số nguyên đồng, hoặc để trống.'],
        self::STOCK => [12, 'Số nguyên từ 0, hoặc để trống nếu chưa cập nhật.'],
        self::SUMMARY => [40, 'Tối đa 500 ký tự.'],
        self::DESCRIPTION => [50, 'Văn bản thường. Xuống dòng trong ô bằng Alt+Enter.'],
        self::PUBLISHED => [12, 'Gõ “Có” để hiển thị ngay. Để trống để lưu bản nháp.'],
    ];

    private const IMAGE_HEADER = '/^Ảnh(?: \d+)?$/u';

    private const MAX_PRICE = 999_999_999_999;

    private const MAX_STOCK = 2_147_483_647;

    private const ROW_HEIGHT = 75;

    /** SKU => name of the example rows in the template, which are never imported. */
    private const SAMPLES = [
        'MAU-01' => '[Mẫu] Lọc dầu động cơ – một ảnh',
        'MAU-02' => '[Mẫu] Má phanh – hai ảnh',
        'MAU-03' => '[Mẫu] Bugi – dùng link ảnh',
    ];

    private const SAMPLE_LINK = 'https://example.com/anh-san-pham.jpg';

    public function writeTemplate(string $target): void
    {
        // Pictures are added to the finished file, which a stream such as php://output does not allow.
        $path = tempnam(sys_get_temp_dir(), 'product-template');

        try {
            $this->writeSheets($path);
            $cell = fn (int $row, int $column): array => [
                'row' => $row, 'column' => $column,
                // Excel's width in characters of 7 pixels plus padding, at 96 pixels per inch.
                'width' => (array_values(self::COLUMNS)[$column][0] * 7 + 5) * 0.75, 'height' => self::ROW_HEIGHT,
            ];
            SheetImages::insert($path, self::samplePicture(), [$cell(2, 0), $cell(3, 0), $cell(3, 1)]);
            copy($path, $target);
        } finally {
            unlink($path);
        }
    }

    private static function samplePicture(): string
    {
        return resource_path('excel/product-sample.png');
    }

    private function writeSheets(string $path): void
    {
        $options = new Options;
        foreach (array_values(self::COLUMNS) as $index => [$width]) {
            $options->setColumnWidth($width, $index + 1);
        }

        $bold = (new Style)->setFontBold();
        $wrap = (new Style)->setShouldWrapText();
        // Explicit text cells: a name that starts with "=" must not become a formula.
        $line = fn (array $values, ?Style $style = null, float $height = 20): Row => (new Row(
            array_map(fn (int|string $value): Cell => is_int($value) ? new NumericCell($value, null) : new StringCell($value, null), $values), $style,
        ))->setHeight($height);

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Sản phẩm')->setSheetView((new SheetView)->setFreezeRow(2));
        $writer->addRow($line(array_keys(self::COLUMNS), $bold));
        $categories = array_values($this->categoryLabels());
        $brands = Brand::query()->selectableFor()->orderBy('name')->pluck('name')->all();
        $grey = (new Style)->setFontItalic()->setFontColor('808080');
        foreach (array_keys(self::SAMPLES) as $index => $sku) {
            $sample = [
                'Ảnh' => $index === 2 ? self::SAMPLE_LINK : '',
                self::NAME => self::SAMPLES[$sku],
                self::SKU => $sku,
                self::CATEGORY => $categories[$index] ?? $categories[0] ?? '',
                self::BRAND => $brands[$index] ?? '',
                self::PRICE => [150000, 320000, ''][$index],
                self::COMPARE_PRICE => [180000, '', ''][$index],
                self::STOCK => [20, 8, ''][$index],
                self::SUMMARY => 'Dòng mẫu, không được nhập',
                self::DESCRIPTION => 'Mô tả sản phẩm',
                self::PUBLISHED => ['Có', '', 'Không'][$index],
            ];
            $writer->addRow($line(array_map(fn (string $header): int|string => $sample[$header] ?? '', array_keys(self::COLUMNS)), $grey, self::ROW_HEIGHT));
        }
        // Rows tall enough for a picture, with SKU as text so that leading zeros stay.
        $asText = (new Style)->setFormat('@');
        $blank = array_map(fn (string $header): Cell => new StringCell('', $header === self::SKU ? $asText : null), array_keys(self::COLUMNS));
        for ($index = 0; $index < self::MAX_ROWS; $index++) {
            $writer->addRow((new Row($blank))->setHeight(self::ROW_HEIGHT));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Hướng dẫn')->setColumnWidth(110, 2);
        $writer->addRow($line(['Cột', 'Cách điền'], $bold));
        $writer->addRow($line(['Dòng mẫu', 'Các dòng chữ xám có tên bắt đầu bằng “[Mẫu]” chỉ để tham khảo và không được nhập. Có thể xóa hoặc để nguyên, rồi điền sản phẩm từ dòng 5.'], $wrap, 34));
        foreach (self::COLUMNS as $header => [, $help]) {
            $writer->addRow($line([$header, $help], $wrap, mb_strlen($help) > 220 ? 85 : 34));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Danh sách')->setColumnWidth(50, 1, 2);
        $writer->addRow($line([self::CATEGORY, self::BRAND], $bold));
        for ($index = 0; $index < max(count($categories), count($brands)); $index++) {
            $writer->addRow($line([$categories[$index] ?? '', $brands[$index] ?? '']));
        }
        $writer->close();
    }

    /**
     * Create one product per row. One invalid row rejects the whole file.
     *
     * @return int Number of products created.
     */
    public function import(string $path, User $actor): int
    {
        try {
            $images = new SheetImages($path);
            $pictures = $images->byRow();
            unset($pictures[1]); // A logo beside the header is not a product picture.
            [$pictures, $samples] = $this->separateSamples($pictures, $images);
            $rows = $this->read($path, $pictures, $samples);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->rejectIf(['Không đọc được file. Hãy lưu dưới dạng Excel (.xlsx) rồi thử lại.']);
        }

        [$products, $entries] = $this->validate($rows, $images, $actor);

        $uploaded = [];
        $line = 0;
        $uploading = true;
        try {
            foreach ($entries as $entry => $name) {
                $line = collect($products)->first(fn (array $product): bool => in_array($entry, array_column($product['images'], 'entry'), true))['line'];
                $uploaded[$entry] = $this->upload($images->contents($entry), $name, $actor);
            }

            $uploading = false;
            DB::transaction(function () use ($products, $uploaded, &$line): void {
                foreach ($products as $product) {
                    $line = $product['line'];
                    $urls = array_values(array_unique(array_map(
                        fn (array $image): string => $image['url'] ?? $uploaded[$image['entry']]->publicUrl(), $product['images'],
                    )));
                    $record = Product::create([
                        ...$product['attributes'],
                        'slug' => UniqueSlug::make(Product::class, $product['attributes']['name'], 'san-pham'),
                        'image_path' => $urls[0] ?? null,
                        'gallery' => array_slice($urls, 1),
                    ]);
                    $record->syncAdditionalCategories($product['categories']);
                }
            });
        } catch (Throwable $exception) {
            $this->discard($uploaded);
            if ($exception instanceof UniqueConstraintViolationException) {
                $this->rejectIf(["Dòng {$line}: SKU hoặc đường dẫn vừa được người khác dùng. Hãy kiểm tra rồi nhập lại."]);
            }
            report($exception);
            $this->rejectIf(["Dòng {$line}: ".($uploading ? 'không tải được ảnh lên kho ảnh' : 'không lưu được sản phẩm').'. Hãy thử lại sau.']);
        }

        return count($products);
    }

    /**
     * Take out the template's example picture, so that it is never uploaded.
     *
     * @param  array<int, list<array{column: int, entry: string}>>  $pictures
     * @return array{array<int, list<array{column: int, entry: string}>>, array<int, true>} Real pictures, and the rows that held the example.
     */
    private function separateSamples(array $pictures, SheetImages $images): array
    {
        $size = filesize(self::samplePicture());
        $hash = sha1_file(self::samplePicture());
        $known = [];
        $samples = [];

        foreach ($pictures as $line => $row) {
            $real = array_filter($row, function (array $picture) use ($images, $size, $hash, &$known): bool {
                $entry = $picture['entry'];

                return ! ($known[$entry] ??= $images->size($entry) === $size && sha1($images->contents($entry)) === $hash);
            });
            if (count($real) < count($row)) {
                $samples[$line] = true;
            }
            $pictures[$line] = array_values($real);
        }

        return [array_filter($pictures), $samples];
    }

    /**
     * @param  array<int, list<array{column: int, entry: string}>>  $pictures
     * @param  array<int, true>  $samples  Rows that still show the example picture.
     * @return array<int, array{values: array<string, mixed>, images: list<array{url?: string, entry?: string}>, broken: bool, sample: bool}> Keyed by Excel row number.
     */
    private function read(string $path, array $pictures, array $samples): array
    {
        $options = new ReaderOptions;
        // Otherwise blank rows are not counted and pictures would move to another product.
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $rows = [];

        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $headers = null;
                $line = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $values = array_map($this->cellValue(...), $row->getCells());

                    if ($headers === null) {
                        $headers = array_filter($values, fn (mixed $value): bool => is_string($value) && $value !== '');
                        $missing = array_diff(self::REQUIRED, $headers);
                        if ($missing !== []) {
                            $this->rejectIf(['Dòng đầu thiếu cột “'.implode('”, “', $missing).'”. Hãy dùng file mẫu.']);
                        }

                        continue;
                    }

                    $filled = array_filter(array_intersect_key($values, $headers), fn (mixed $value): bool => $value !== '');
                    if ($filled === [] && ! isset($pictures[$line])) {
                        continue;
                    }
                    $data = $this->row($headers, $values, $pictures[$line] ?? []);
                    $data['sample'] = isset($samples[$line]);
                    if ((self::SAMPLES[$this->text($data['values'][self::SKU] ?? '')] ?? null) === ($data['values'][self::NAME] ?? '')
                        // A picture of the user's own is reported instead of vanishing without a word.
                        && ! isset($pictures[$line])) {
                        continue;
                    }
                    if (count($rows) === self::MAX_ROWS) {
                        $this->rejectIf(['File có quá '.self::MAX_ROWS.' sản phẩm. Hãy chia thành nhiều file.']);
                    }
                    $rows[$line] = $data;
                    unset($pictures[$line]);
                }

                break; // Only the first sheet holds products.
            }
        } finally {
            $reader->close();
        }

        // Pictures below the last written row.
        foreach (array_keys($pictures) as $line) {
            $rows[$line] = ['values' => [], 'images' => [], 'broken' => false, 'sample' => false];
        }
        if ($rows === []) {
            $this->rejectIf(['File chưa có sản phẩm nào.']);
        }
        ksort($rows);

        return $rows;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, mixed>  $values
     * @param  list<array{column: int, entry: string}>  $pictures
     * @return array{values: array<string, mixed>, images: list<array{url?: string, entry?: string}>, broken: bool}
     */
    private function row(array $headers, array $values, array $pictures): array
    {
        $named = [];
        $images = [];
        $broken = false;

        foreach ($headers as $column => $header) {
            $value = $values[$column] ?? '';
            if (! preg_match(self::IMAGE_HEADER, $header)) {
                $named[$header] ??= $value;

                continue;
            }
            // A picture inside the cell reads as an error or a formula, so only its absence is a problem.
            if (in_array($column, array_column($pictures, 'column'), true) && (! is_string($value) || ! str_starts_with($value, 'http'))) {
                continue;
            }
            if ($value === false) {
                $broken = true;
            }
            foreach (preg_split('/\s+/u', $this->text($value), -1, PREG_SPLIT_NO_EMPTY) as $url) {
                $images[] = ['column' => $column, 'url' => $url];
            }
        }

        $images = [...$pictures, ...$images];
        usort($images, fn (array $a, array $b): int => $a['column'] <=> $b['column']);

        return ['values' => $named, 'images' => $images, 'broken' => $broken];
    }

    /**
     * @param  array<int, array{values: array<string, mixed>, images: list<array{url?: string, entry?: string}>, broken: bool, sample: bool}>  $rows
     * @return array{list<array<string, mixed>>, array<string, string>} Products, and the pictures to upload (zip entry => file name).
     */
    private function validate(array $rows, SheetImages $images, User $actor): array
    {
        $categories = $this->categoryIds();
        $brands = Brand::query()->selectableFor()->pluck('id', 'name')->mapWithKeys(fn (int $id, string $name): array => [$this->key($name) => $id]);
        $skus = array_filter(array_map(fn (array $row): string => $this->text($row['values'][self::SKU] ?? ''), $rows));
        $taken = Product::query()->whereIn('sku', array_values($skus))->pluck('sku')->flip();
        $lines = [];
        $errors = [];
        $products = [];
        $entries = [];
        $types = [];

        foreach ($rows as $line => $row) {
            $value = fn (string $column): mixed => $row['values'][$column] ?? '';
            $problems = [];
            $broken = array_keys($row['values'], false, true);
            if ($broken !== []) {
                $problems[] = 'ô “'.implode('”, “', $broken).'” có công thức hoặc giá trị không đọc được';
            }

            $name = $this->text($value(self::NAME));
            $sku = $this->text($value(self::SKU));
            $summary = $this->text($value(self::SUMMARY));
            foreach ([self::NAME => $name, self::SKU => $sku] as $column => $text) {
                if ($text === '' && ! in_array($column, $broken, true)) {
                    $problems[] = 'thiếu '.$column;
                } elseif (mb_strlen($text) > 255) {
                    $problems[] = $column.' dài quá 255 ký tự';
                }
            }
            if ($sku !== '' && isset($taken[$sku])) {
                $problems[] = 'SKU “'.$sku.'” đã có trong cửa hàng';
            } elseif ($sku !== '' && isset($lines[$sku])) {
                $problems[] = 'SKU “'.$sku.'” bị lặp với dòng '.$lines[$sku];
            }
            $lines[$sku] ??= $line;
            if (isset(self::SAMPLES[$sku]) || in_array($name, self::SAMPLES, true)) {
                $problems[] = 'tên hoặc SKU vẫn là của dòng mẫu';
            }
            if ($row['sample'] || in_array(self::SAMPLE_LINK, array_column($row['images'], 'url'), true)) {
                $problems[] = 'ảnh vẫn là ảnh mẫu, hãy thay hoặc xóa';
            }
            if (mb_strlen($summary) > 500) {
                $problems[] = 'tóm tắt dài quá 500 ký tự';
            }

            $categoryIds = [];
            $labels = array_filter(array_map(trim(...), preg_split('/[;\n]/u', $this->text($value(self::CATEGORY)))), fn (string $label): bool => $label !== '');
            if ($labels === [] && ! in_array(self::CATEGORY, $broken, true)) {
                $problems[] = 'thiếu danh mục';
            }
            foreach ($labels as $label) {
                $ids = $categories[$this->key($label)] ?? [];
                match (count($ids)) {
                    0 => $problems[] = 'không có danh mục “'.$label.'”',
                    1 => $categoryIds[] = $ids[0],
                    default => $problems[] = 'nhiều danh mục tên “'.$label.'”, hãy ghi “Danh mục cha › '.$label.'”',
                };
            }

            $brand = $this->text($value(self::BRAND));
            if ($brand !== '' && ! isset($brands[$this->key($brand)])) {
                $problems[] = 'không có thương hiệu “'.$brand.'”';
            }

            $numbers = [];
            foreach ([self::PRICE => self::MAX_PRICE, self::COMPARE_PRICE => self::MAX_PRICE, self::STOCK => self::MAX_STOCK] as $column => $max) {
                $numbers[$column] = $value($column) === '' ? null : $this->number($value($column), $max);
                if ($numbers[$column] === false && ! in_array($column, $broken, true)) {
                    $problems[] = mb_strtolower($column).' phải là số nguyên từ 0';
                }
            }

            $published = match (mb_strtolower($this->text($value(self::PUBLISHED)))) {
                '', 'không', '0' => false,
                'có', 'x', '1' => true,
                default => null,
            };
            if ($published === null) {
                $problems[] = 'cột “'.self::PUBLISHED.'” chỉ nhận “Có” hoặc “Không”';
            }

            if ($row['broken']) {
                $problems[] = 'không đọc được ảnh trong ô, hãy chèn lại ảnh hoặc dán link';
            }
            foreach ($row['images'] as $image) {
                if (isset($image['url'])) {
                    if (strlen($image['url']) > 2048 || ! preg_match(ProductMediaField::IMAGE_URL, $image['url']) || MediaStorage::isVideoUrl($image['url'])) {
                        $problems[] = 'link ảnh “'.mb_strimwidth($image['url'], 0, 60, '…').'” không hợp lệ, cần bắt đầu bằng https://';
                    }

                    continue;
                }

                $entry = $image['entry'];
                $types[$entry] ??= $this->imageProblem($images, $entry);
                if ($types[$entry] !== '') {
                    $problems[] = $types[$entry];
                }
                $entries[$entry] ??= ($sku !== '' ? $sku : 'san-pham').'.'.pathinfo($entry, PATHINFO_EXTENSION);
            }

            if ($problems !== []) {
                $errors[] = "Dòng {$line}: ".implode('; ', array_unique($problems)).'.';

                continue;
            }

            $products[] = [
                'line' => $line,
                'attributes' => [
                    'name' => $name,
                    'sku' => $sku,
                    'category_id' => $categoryIds[0],
                    'brand_id' => $brand === '' ? null : $brands[$this->key($brand)],
                    'price_vnd' => $numbers[self::PRICE],
                    'compare_at_price_vnd' => $numbers[self::COMPARE_PRICE],
                    'stock_quantity' => $numbers[self::STOCK],
                    'summary' => $summary === '' ? null : $summary,
                    'description_html' => $this->paragraphs($this->text($value(self::DESCRIPTION))),
                    'is_published' => $published,
                    'is_featured' => false,
                    'variants_enabled' => false,
                ],
                'categories' => array_values(array_unique($categoryIds)),
                'images' => $row['images'],
            ];
        }

        if ($entries !== []) {
            if (count($entries) > self::MAX_IMAGES) {
                array_unshift($errors, 'File có quá '.self::MAX_IMAGES.' ảnh. Hãy chia thành nhiều file.');
            }
            if (! MediaStorage::enabled()) {
                array_unshift($errors, 'Kho ảnh chưa được cấu hình nên chỉ dùng được link ảnh.');
            } elseif (Gate::forUser($actor)->denies('create', MediaFile::class)) {
                array_unshift($errors, 'Tài khoản của bạn không có quyền tải ảnh lên nên chỉ dùng được link ảnh.');
            }
        }
        $this->rejectIf($errors);

        return [$products, $entries];
    }

    /** Empty when the picture can be uploaded. */
    private function imageProblem(SheetImages $images, string $entry): string
    {
        // Checked before unpacking, so a small file cannot expand into a huge picture.
        if ($images->size($entry) > MediaStorage::MAX_KILOBYTES * 1024) {
            return 'ảnh lớn hơn 5 MB';
        }

        return isset(MediaStorage::EXTENSIONS[(new finfo(FILEINFO_MIME_TYPE))->buffer($images->contents($entry))])
            ? ''
            : 'ảnh phải là JPG, PNG, WebP, GIF hoặc AVIF';
    }

    private function upload(string $contents, string $name, User $actor): MediaFile
    {
        $path = tempnam(sys_get_temp_dir(), 'product-image');

        try {
            file_put_contents($path, $contents);

            // "test" only skips the check that PHP itself received the file in this request.
            return app(MediaStorage::class)->store(new UploadedFile($path, $name, test: true), $actor, 'products');
        } finally {
            unlink($path);
        }
    }

    /** @param array<string, MediaFile> $files */
    private function discard(array $files): void
    {
        foreach ($files as $file) {
            try {
                Storage::disk('s3')->delete($file->object_key);
                $file->delete();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /** @return array<int, string> */
    private function categoryLabels(): array
    {
        return Category::query()->with('parent')->get()->mapWithKeys(fn (Category $category): array => [
            $category->id => $category->parent ? $category->parent->name.' › '.$category->name : $category->name,
        ])->sort()->all();
    }

    /** @return array<string, list<int>> Ids by full label and by bare name. */
    private function categoryIds(): array
    {
        $ids = [];
        $names = Category::query()->pluck('name', 'id');
        foreach ($this->categoryLabels() as $id => $label) {
            foreach (array_unique([$this->key($label), $this->key($names[$id])]) as $key) {
                $ids[$key][] = $id;
            }
        }

        return $ids;
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    /** False marks a value that cannot be trusted; an empty cell is ''. */
    private function cellValue(Cell $cell): mixed
    {
        $value = match (true) {
            $cell instanceof ErrorCell => false,
            $cell instanceof BooleanCell => $cell->getValue() ? 'Có' : 'Không',
            // A formula that was never calculated also reads as 0, so 0 has to be typed in.
            $cell instanceof FormulaCell => $cell->getComputedValue() ?: false,
            default => $cell->getValue() ?? '',
        };

        return match (true) {
            is_string($value) => trim($value),
            is_int($value), is_float($value), $value === false => $value,
            default => false, // Dates.
        };
    }

    private function text(mixed $value): string
    {
        // Excel stores every number as a decimal, so SKU 12345 can arrive as 12345.0.
        return is_float($value) && floor($value) === $value ? sprintf('%.0f', $value) : (is_scalar($value) ? (string) $value : '');
    }

    private function number(mixed $value, int $max): int|false
    {
        $text = $this->text($value);
        // Typed as text with thousands separators: 1.500.000 or 1,500,000.
        if (is_string($value) && preg_match('/^\d{1,3}(?:([.,])\d{3})(?:\1\d{3})*$/', $text)) {
            $text = str_replace(['.', ','], '', $text);
        }

        return filter_var($text, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);
    }

    private function paragraphs(string $text): ?string
    {
        $paragraphs = preg_split('/\R{2,}/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return $paragraphs === [] ? null : implode('', array_map(
            fn (string $paragraph): string => '<p>'.preg_replace('/\R/u', '<br>', e(trim($paragraph))).'</p>', $paragraphs,
        ));
    }

    /**
     * The first message sums up, and each further message is one row.
     *
     * @param  list<string>  $errors
     */
    private function rejectIf(array $errors): void
    {
        if ($errors === []) {
            return;
        }

        throw ValidationException::withMessages(['file' => count($errors) === 1
            ? $errors[0].' Chưa có sản phẩm nào được tạo.'
            : ['Có '.count($errors).' lỗi, chưa có sản phẩm nào được tạo. Hãy sửa rồi nhập lại file:', ...$errors]]);
    }
}
