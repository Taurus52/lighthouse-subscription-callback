<?php

declare(strict_types=1);

function coverageColor(float $percent): string
{
    foreach ([90 => 'green', 80 => 'yellowgreen', 70 => 'yellow', 50 => 'orange'] as $min => $color) {
        if ($percent >= $min) {
            return $color;
        }
    }

    return 'red';
}

function assertCoverageColors(): void
{
    foreach ([
        [100.0, 'green'],
        [90.0, 'green'],
        [89.99, 'yellowgreen'],
        [80.0, 'yellowgreen'],
        [79.99, 'yellow'],
        [70.0, 'yellow'],
        [69.99, 'orange'],
        [50.0, 'orange'],
        [49.99, 'red'],
        [0.0, 'red'],
    ] as [$percent, $color]) {
        if (coverageColor($percent) !== $color) {
            fwrite(STDERR, "coverage color mismatch for {$percent}\n");
            exit(1);
        }
    }
}

function writeBadge(string $path, array $badge): void
{
    $json = json_encode($badge, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        fwrite(STDERR, "Cannot encode {$path}\n");
        exit(1);
    }

    $directory = dirname($path);
    if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
        fwrite(STDERR, "Cannot create {$directory}\n");
        exit(1);
    }

    file_put_contents($path, $json."\n");
}

assertCoverageColors();

$root = dirname(__DIR__, 2);
$junitPath = $root.'/build/junit.xml';
$cloverPath = $root.'/build/clover.xml';

foreach ([$junitPath, $cloverPath] as $path) {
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
$passed = ($failures + $errors) === 0;

writeBadge($root.'/.github/badges/tests.json', [
    'schemaVersion' => 1,
    'label' => 'tests',
    'message' => $passed ? $tests.' passed' : 'failed',
    'color' => $passed ? 'brightgreen' : 'red',
]);

writeBadge($root.'/.github/badges/coverage.json', [
    'schemaVersion' => 1,
    'label' => 'coverage',
    'message' => $percentText.'%',
    'color' => coverageColor($percent),
]);
