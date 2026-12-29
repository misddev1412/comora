<?php

return [

    // Shared with the SFTP container. Each account has its own folder in here.
    'root' => env('SFTP_ROOT', storage_path('app/sftp')),

    // SFTP account => email of the admin account that owns its pictures, e.g. "lan=lan@example.com,minh=minh@example.com".
    'accounts' => collect(explode(',', (string) env('SFTP_ACCOUNTS', '')))
        ->map(fn (string $pair): array => array_map(trim(...), explode('=', $pair, 2)))
        ->filter(fn (array $pair): bool => count($pair) === 2 && preg_match('/^[a-z][a-z0-9-]{0,30}$/', $pair[0]) === 1 && $pair[1] !== '')
        ->mapWithKeys(fn (array $pair): array => [$pair[0] => strtolower($pair[1])])
        ->all(),

];
