<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$readmePath = $root.'/README.md';
$junitPath = $root.'/build/junit.xml';
$cloverPath = $root.'/build/clover.xml';

foreach ([$readmePath, $junitPath, $cloverPath] as $path) {
    if (! is_file($path)) {
        fwrite(STDERR, "Missing {$path}\n");
        exit(1);
    }
}

$junit = simplexml_load_file($junitPath);
$clover = simplexml_load_file($cloverPath);
if ($junit === false || $clover === false) {
    fwrite(STDERR, "Cannot parse reports\n");
    exit(1);
}

$tests = 0;
$failures = 0;
$errors = 0;
foreach ($junit->testsuite as $suite) {
    $tests += (int) $suite['tests'];
    $failures += (int) $suite['failures'];
    $errors += (int) $suite['errors'];
}

$metrics = null;
foreach ($clover->project->metrics as $candidate) {
    if (isset($candidate['statements'])) {
        $metrics = $candidate;
    }
}

if ($metrics === null) {
    fwrite(STDERR, "Clover project metrics missing\n");
    exit(1);
}

$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$percent = $statements === 0 ? 0.0 : ($covered / $statements) * 100;
$percentText = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
$status = ($failures + $errors) === 0 ? 'успешно' : 'провал';

$block = <<<MD
<!-- metrics:start -->
- Статус тестов: {$status}
- Тестов: {$tests}
- Покрытие строк: {$percentText}%
<!-- metrics:end -->
MD;

$readme = file_get_contents($readmePath);
if ($readme === false || ! str_contains($readme, '<!-- metrics:start -->') || ! str_contains($readme, '<!-- metrics:end -->')) {
    fwrite(STDERR, "README metrics markers missing\n");
    exit(1);
}

$updated = preg_replace(
    '/<!-- metrics:start -->.*?<!-- metrics:end -->/s',
    $block,
    $readme,
    1,
);

if (! is_string($updated)) {
    fwrite(STDERR, "Cannot replace metrics block\n");
    exit(1);
}

file_put_contents($readmePath, $updated);
