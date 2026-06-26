<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use OpenTelemetry\Examples\ProfilingHarness\Workload;

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$started = microtime(true);

try {
    $payload = match ($path) {
        '/' => [
            'name' => 'php-profiling-harness',
            'endpoints' => ['/health', '/cpu', '/mixed', '/recursive', '/io', '/error'],
        ],
        '/health' => ['ok' => true],
        '/cpu' => Workload::cpu(queryInt('seconds', 6)),
        '/mixed' => Workload::mixed(queryInt('seconds', 8)),
        '/recursive' => [
            'scenario' => 'recursive',
            'result' => Workload::recursive(queryInt('depth', 16)),
        ],
        '/io' => Workload::io(queryInt('seconds', 4)),
        '/error' => Workload::exceptions(queryInt('count', 200)),
        default => notFound($path),
    };

    $status = ($payload['error'] ?? null) === 'not_found' ? 404 : 200;
} catch (Throwable $throwable) {
    $status = 500;
    $payload = [
        'error' => 'internal_error',
        'message' => $throwable->getMessage(),
    ];
}

$payload['elapsed_ms'] = (int) round((microtime(true) - $started) * 1000);

http_response_code($status);
header('Content-Type: application/json');
echo json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

function queryInt(string $name, int $default): int
{
    $value = $_GET[$name] ?? null;
    if (!is_string($value) || !ctype_digit($value)) {
        return $default;
    }

    return max(1, (int) $value);
}

function notFound(string $path): array
{
    return [
        'error' => 'not_found',
        'path' => $path,
    ];
}
