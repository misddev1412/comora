<?php

namespace App\Console\Commands;

use App\Import\LegacyCopyReader;
use App\Import\LegacyShopImport;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportLegacyShop extends Command
{
    protected $signature = 'comora:import-legacy {path : PostgreSQL text dump file or - for stdin} {--dry-run : Read and validate data, then roll back}';

    protected $description = 'Import the approved catalog and customer requests from a legacy PostgreSQL dump';

    public function handle(LegacyCopyReader $reader, LegacyShopImport $import): int
    {
        $path = $this->argument('path');
        if ($path !== '-' && (! is_file($path) || ! is_readable($path))) {
            $this->error('Không đọc được file dump.');

            return self::FAILURE;
        }
        $stream = $path === '-' ? STDIN : fopen($path, 'rb');

        try {
            $source = $reader->read($stream, LegacyShopImport::TABLES);
            $this->line('Database đích: '.DB::connection()->getDatabaseName());
            $report = $import->run($source, (bool) $this->option('dry-run'));
            $this->table(['Nhóm dữ liệu', 'Số lượng'], collect($report)->map(fn (int $count, string $label) => [$label, $count])->values());
        } catch (QueryException $exception) {
            $this->error('Đã hoàn tác. PostgreSQL từ chối dữ liệu (SQLSTATE '.$exception->getCode().').');

            return self::FAILURE;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (\Throwable $exception) {
            $this->error('Đã dừng nhập vì dữ liệu không đúng định dạng ('.$exception::class.' tại '.basename($exception->getFile()).':'.$exception->getLine().').');

            return self::FAILURE;
        } finally {
            if ($stream !== STDIN && is_resource($stream)) {
                fclose($stream);
            }
        }

        $this->info($this->option('dry-run') ? 'Đã kiểm tra và hoàn tác toàn bộ dữ liệu nhập thử.' : 'Đã lưu dữ liệu.');

        return self::SUCCESS;
    }
}
