<?php

namespace App\Import;

use RuntimeException;

class LegacyCopyReader
{
    /** @param resource $stream */
    public function read($stream, array $wanted): array
    {
        $blocks = [];
        $table = null;
        $columns = [];

        while (($line = fgets($stream)) !== false) {
            $line = rtrim($line, "\r\n");

            if ($table !== null) {
                if ($line === '\\.') {
                    $table = null;

                    continue;
                }

                if (! isset($blocks[$table])) {
                    continue;
                }

                $fields = explode("\t", $line);
                if (count($fields) !== count($columns) || count($blocks[$table]) >= 20000 || strlen($line) > 1048576) {
                    throw new RuntimeException("Dữ liệu COPY không hợp lệ trong bảng {$table}.");
                }

                $blocks[$table][] = array_combine($columns, array_map(
                    fn (string $value) => $value === '\\N' ? null : stripcslashes($value),
                    $fields,
                ));

                continue;
            }

            if (preg_match('/^COPY public\.([a-z0-9_]+) \(([a-z0-9_, ]+)\) FROM stdin;$/D', $line, $parts) !== 1) {
                continue;
            }

            $table = $parts[1];
            $columns = explode(', ', $parts[2]);
            if (in_array($table, $wanted, true)) {
                if (array_key_exists($table, $blocks)) {
                    throw new RuntimeException("Bảng {$table} có nhiều khối COPY.");
                }
                $blocks[$table] = [];
            }
        }

        if ($table !== null || array_diff($wanted, array_keys($blocks)) !== []) {
            throw new RuntimeException('Dump bị cắt hoặc thiếu các bảng COPY cần thiết.');
        }

        return $blocks;
    }
}
