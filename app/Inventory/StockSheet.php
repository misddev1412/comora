<?php

namespace App\Inventory;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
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

/** Stock as an Excel file: export the items, fill in the new quantities, import the same file. */
class StockSheet
{
    public const MAX_ROWS = 5000;

    private const CODE = 'Mã';

    private const SKU = 'SKU';

    private const CURRENT = 'Tồn hiện tại';

    private const NEW = 'Tồn mới';

    /** Header => column width. */
    private const COLUMNS = [
        self::CODE => 10, self::SKU => 20, 'Sản phẩm' => 48, 'Biến thể' => 20, 'Danh mục' => 24, self::CURRENT => 14, self::NEW => 14,
    ];

    private const SHOWN_ERRORS = 5;

    /** @param iterable<StockItem> $items */
    public function write(iterable $items, string $path): void
    {
        $options = new Options;
        foreach (array_values(self::COLUMNS) as $index => $width) {
            $options->setColumnWidth($width, $index + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Tồn kho')->setSheetView((new SheetView)->setFreezeRow(2));
        $writer->addRow(Row::fromValues(array_keys(self::COLUMNS), (new Style)->setFontBold()));

        // Explicit text cells: a name that starts with "=" must not become a formula.
        $text = fn (?string $value): Cell => new StringCell((string) $value, null);
        foreach ($items as $item) {
            $writer->addRow(new Row([
                $text($item->id),
                $text($item->sku),
                $text($item->product_name),
                $text($item->variant_name),
                $text($item->product->category?->name),
                $item->stock_quantity === null ? $text('') : new NumericCell($item->stock_quantity, null),
                $text(''),
            ]));
        }
        $writer->close();
    }

    /**
     * Set the quantity of every row with a value in "Tồn mới". One invalid row rejects the whole file.
     *
     * @return int Number of items changed.
     */
    public function import(string $path, string $reason, User $actor): int
    {
        $rows = $this->read($path);
        $items = StockItem::query()->with('product')
            ->whereIn('id', $rows->pluck('code')->filter()->all())
            ->orWhereIn('sku', $rows->where('code', '')->pluck('sku')->filter()->all())
            ->get();
        $byCode = $items->keyBy('id');
        $bySku = $items->groupBy('sku');
        $errors = [];
        $changes = [];

        foreach ($rows as $line => $row) {
            $matches = $row['code'] !== '' ? collect([$byCode->get($row['code'])])->filter() : $bySku->get($row['sku'], collect());
            $item = $matches->first();
            $error = match (true) {
                $row['code'] === '' && $row['sku'] === '' => 'thiếu mã và SKU',
                $matches->isEmpty() => 'không tìm thấy “'.($row['code'] ?: $row['sku']).'”',
                $matches->count() > 1 => 'nhiều mặt hàng có cùng SKU “'.$row['sku'].'”, hãy dùng cột Mã',
                isset($changes[$item->id]) => 'mặt hàng bị lặp với dòng '.$changes[$item->id]['line'],
                $row['new'] === false => 'tồn mới phải là số nguyên từ 0 đến '.number_format(AdjustStock::MAX_QUANTITY, 0, ',', '.').', gõ trực tiếp thay cho công thức',
                $row['current'] === false => 'tồn hiện tại không hợp lệ, hãy xuất lại file',
                default => null,
            };
            if ($error !== null) {
                $errors[] = "Dòng {$line}: {$error}.";

                continue;
            }

            $changes[$item->id] = ['line' => $line, 'item' => $item, ...$row];
        }
        $this->rejectIf($errors);

        return DB::transaction(function () use ($changes, $reason, $actor): int {
            $changed = 0;
            $errors = [];
            // Always lock products in the same order.
            foreach (collect($changes)->sortBy(['item.product_id', 'item.variant_id']) as $change) {
                $item = $change['item'];
                $data = ['variant_id' => $item->variant_id, 'quantity' => $change['new'], 'reason' => $reason];
                if ($change['has_current']) {
                    $data['expected'] = $change['current'];
                }
                if ($change['new'] === ($change['has_current'] ? $change['current'] : $item->stock_quantity)) {
                    continue;
                }

                try {
                    app(AdjustStock::class)->adjust($item->product, $data, $actor);
                    $changed++;
                } catch (ValidationException $exception) {
                    $errors[$change['line']] = "Dòng {$change['line']}: {$exception->getMessage()}";
                }
            }
            ksort($errors);
            $this->rejectIf(array_values($errors));

            return $changed;
        });
    }

    /** @return Collection<int, array{code: string, sku: string, new: int|false, current: int|false|null, has_current: bool}> Keyed by Excel row number. */
    private function read(string $path): Collection
    {
        $rows = collect();
        $options = new ReaderOptions;
        // Otherwise blank rows are not counted and errors name the wrong Excel row.
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);

        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $columns = null;
                $line = $filled = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    if ($row->isEmpty()) {
                        continue;
                    }
                    if (++$filled > self::MAX_ROWS + 1) {
                        $this->rejectIf(['File có quá '.number_format(self::MAX_ROWS, 0, ',', '.').' dòng. Hãy chia thành nhiều file.']);
                    }
                    $values = array_map($this->cellValue(...), $row->getCells());
                    $values = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $values);

                    if ($columns === null) {
                        $columns = array_flip(array_filter($values, is_string(...)));
                        if (! isset($columns[self::NEW]) || ! (isset($columns[self::CODE]) || isset($columns[self::SKU]))) {
                            $this->rejectIf(['Dòng đầu phải có cột “'.self::NEW.'” và cột “'.self::CODE.'” hoặc “'.self::SKU.'”. Hãy dùng file từ nút Xuất Excel.']);
                        }

                        continue;
                    }

                    $value = fn (string $column): mixed => isset($columns[$column]) ? ($values[$columns[$column]] ?? null) : null;
                    $new = $value(self::NEW);
                    if ($new === null || $new === '') {
                        continue;
                    }
                    $current = $value(self::CURRENT);
                    $rows[$line] = [
                        'code' => $this->text($value(self::CODE)),
                        'sku' => $this->text($value(self::SKU)),
                        'new' => $this->quantity($new),
                        'current' => $current === null || $current === '' ? null : $this->quantity($current),
                        'has_current' => isset($columns[self::CURRENT]),
                    ];
                }

                break; // Only the first sheet holds stock.
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            $this->rejectIf(['Không đọc được file. Hãy lưu dưới dạng Excel (.xlsx) rồi thử lại.']);
        } finally {
            $reader->close();
        }

        if ($rows->isEmpty()) {
            $this->rejectIf(['Chưa có số nào ở cột “'.self::NEW.'”.']);
        }

        return $rows;
    }

    /** False marks a value that cannot be trusted. */
    private function cellValue(Cell $cell): mixed
    {
        return match (true) {
            $cell instanceof ErrorCell => false,
            // A formula that was never calculated also reads as 0, so 0 has to be typed in.
            $cell instanceof FormulaCell => $cell->getComputedValue() ?: false,
            default => $cell->getValue(),
        };
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function quantity(mixed $value): int|false
    {
        // Excel stores every number as a decimal, so 12 can arrive as 12.0.
        if (is_float($value) && floor($value) === $value) {
            $value = sprintf('%.0f', $value);
        }

        return is_bool($value) || ! is_scalar($value) ? false : filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => AdjustStock::MAX_QUANTITY],
        ]);
    }

    /** @param list<string> $errors */
    private function rejectIf(array $errors): void
    {
        if ($errors === []) {
            return;
        }

        $more = count($errors) - self::SHOWN_ERRORS;
        throw ValidationException::withMessages(['file' => implode(' ', [
            ...array_slice($errors, 0, self::SHOWN_ERRORS),
            ...($more > 0 ? ["Và {$more} lỗi khác."] : []),
            'Chưa có thay đổi nào được lưu.',
        ])]);
    }
}
