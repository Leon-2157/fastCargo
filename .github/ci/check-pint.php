<?php

$reportPath = tempnam(sys_get_temp_dir(), 'fastcargo-pint-');
if ($reportPath === false) {
    fwrite(STDERR, "Unable to create a temporary Pint report.\n");
    exit(1);
}

try {
    $command = 'vendor/bin/pint --test --no-ansi --format=agent --output-format=agent --output-to-file='.escapeshellarg($reportPath);
    exec($command, $lines, $status);
    $report = json_decode(file_get_contents($reportPath), true);
} finally {
    unlink($reportPath);
}

if (($report['tool'] ?? null) !== 'pint' || ! empty($report['errors'])) {
    fwrite(STDERR, "Pint failed to analyze the source or write a valid report (exit $status).\n");
    foreach ($report['errors'] ?? [] as $error) {
        fwrite(STDERR, $error['path'].': '.$error['message']."\n");
    }
    exit(1);
}

if ($status === 0 && ($report['result'] ?? null) === 'passed') {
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
