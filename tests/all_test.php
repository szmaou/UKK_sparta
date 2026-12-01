<?php

declare(strict_types=1);

// Whole-suite runner: php tests/all_test.php
// Runs every test file in the documented order, each in its own PHP process so
// their global helpers (check/request/...) do not collide.
// Exit 0 = semua lulus, 1 = ada gagal, 2 = ada yang di-skip dan tidak ada gagal.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$tests = [
    'database_config_test.php',
    'security_test.php',
    'database/schema_test.php',
    'http_auth_test.php',
    'http_master_data_test.php',
    'http_users_test.php',
    'http_loans_test.php',
    'http_returns_test.php',
    'http_backoffice_test.php',
];

$failed = [];
$skipped = [];

foreach ($tests as $file) {
    $path = __DIR__ . '/' . $file;
    fwrite(STDOUT, "\n=== {$file} ===\n");
    if (!is_file($path)) {
        fwrite(STDERR, "MISSING: {$file}\n");
        $failed[] = $file;
        continue;
    }

    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path), $code);
    if ($code === 0) {
        continue;
    }
    if ($code === 2) {
        $skipped[] = $file;
        continue;
    }
    $failed[] = $file;
}

fwrite(STDOUT, sprintf(
    "\n%d file: %d lulus, %d gagal, %d skip\n",
    count($tests),
    count($tests) - count($failed) - count($skipped),
    count($failed),
    count($skipped)
));
foreach ($failed as $file) {
    fwrite(STDOUT, "GAGAL: {$file}\n");
}
foreach ($skipped as $file) {
    fwrite(STDOUT, "SKIP: {$file}\n");
}

exit($failed !== [] ? 1 : ($skipped !== [] ? 2 : 0));
