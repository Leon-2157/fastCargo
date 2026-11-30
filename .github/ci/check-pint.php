<?php

$lines = [];
exec('vendor/bin/pint --test --format=json', $lines, $status);
$report = json_decode(implode("\n", $lines), true);

if ($status === 0 && ($report['result'] ?? null) === 'pass') {
    fwrite(STDOUT, "Pint passed.\n");
    exit(0);
}

if ($status !== 1 || ($report['result'] ?? null) !== 'fail' || empty($report['files'])) {
    fwrite(STDERR, "Pint did not return a valid style report.\n");
    exit(1);
}

$baseline = json_decode(file_get_contents(__DIR__.'/pint-baseline.json'), true, flags: JSON_THROW_ON_ERROR);
$violations = 0;

foreach ($report['files'] as $file) {
    $path = $file['path'];
    if (isset($baseline[$path]) && hash_file('sha256', $path) === $baseline[$path]) {
        continue;
    }

    fwrite(STDERR, "$path: ".implode(', ', $file['fixers'])."\n");
    $violations++;
}

printf("Pint: %d unchanged baseline files, %d style violations outside baseline.\n", count($report['files']) - $violations, $violations);
exit($violations > 0 ? 1 : 0);
