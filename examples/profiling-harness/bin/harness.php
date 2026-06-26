#!/usr/bin/env php
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use OpenTelemetry\Examples\ProfilingHarness\Workload;

$scenario = $argv[1] ?? 'mixed';
$options = parseOptions(array_slice($argv, 2));
$seconds = positiveInt($options['seconds'] ?? null, 10);
$depth = positiveInt($options['depth'] ?? null, 16);

$started = microtime(true);
$result = match ($scenario) {
    'cpu' => Workload::cpu($seconds),
    'mixed' => Workload::mixed($seconds),
    'recursive' => ['scenario' => 'recursive', 'result' => Workload::recursive($depth)],
    'io' => Workload::io($seconds),
    'error' => Workload::exceptions(250),
    default => [
        'scenario' => 'unknown',
        'requested' => $scenario,
        'available' => ['cpu', 'mixed', 'recursive', 'io', 'error'],
    ],
};

$result['elapsed_ms'] = (int) round((microtime(true) - $started) * 1000);

echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;

function parseOptions(array $args): array
{
    $options = [];
    foreach ($args as $arg) {
        if (!str_starts_with($arg, '--') || !str_contains($arg, '=')) {
            continue;
        }

        [$key, $value] = explode('=', substr($arg, 2), 2);
        $options[$key] = $value;
    }

    return $options;
}

function positiveInt(?string $value, int $default): int
{
    if ($value === null || !ctype_digit($value)) {
        return $default;
    }

    return max(1, (int) $value);
}
