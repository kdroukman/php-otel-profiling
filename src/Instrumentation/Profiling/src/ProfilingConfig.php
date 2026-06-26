<?php

declare(strict_types=1);

namespace OpenTelemetry\Contrib\Instrumentation\Profiling;

final class ProfilingConfig
{
    private const ENV_ENABLED = 'SPLUNK_PROFILER_ENABLED';
    private const ENV_SNAPSHOT_ENABLED = 'SPLUNK_SNAPSHOT_PROFILER_ENABLED';
    private const ENV_SNAPSHOT_SELECTION_PROBABILITY = 'SPLUNK_SNAPSHOT_SELECTION_PROBABILITY';
    private const ENV_SNAPSHOT_SAMPLING_INTERVAL = 'SPLUNK_SNAPSHOT_SAMPLING_INTERVAL';
    private const ENV_LOGS_ENDPOINT = 'SPLUNK_PROFILER_LOGS_ENDPOINT';
    private const ENV_CALLSTACK_INTERVAL = 'SPLUNK_PROFILER_CALL_STACK_INTERVAL';
    private const ENV_OTLP_LOGS_ENDPOINT = 'OTEL_EXPORTER_OTLP_LOGS_ENDPOINT';
    private const ENV_OTLP_ENDPOINT = 'OTEL_EXPORTER_OTLP_ENDPOINT';

    private const DEFAULT_ENDPOINT = 'http://localhost:4318';
    private const DEFAULT_CALLSTACK_INTERVAL_MS = 1000;
    private const DEFAULT_SNAPSHOT_SAMPLING_INTERVAL_MS = 10;
    private const DEFAULT_SNAPSHOT_SELECTION_PROBABILITY = 0.01;
    private const DEFAULT_COLLECTION_DURATION_MS = 30000;

    public function __construct(
        public readonly bool $enabled,
        public readonly bool $snapshotEnabled,
        public readonly int $callstackIntervalMs,
        public readonly int $snapshotSamplingIntervalMs,
        public readonly float $snapshotSelectionProbability,
        public readonly int $collectionDurationMs,
        public readonly string $endpoint,
        public readonly string $instrumentationSource,
    ) {
    }

    public static function isEnabled(): bool
    {
        return (self::parseBool(getenv(self::ENV_ENABLED)) ?? false)
            || (self::parseBool(getenv(self::ENV_SNAPSHOT_ENABLED)) ?? false);
    }

    public static function fromEnvironment(): self
    {
        $enabled = self::parseBool(getenv(self::ENV_ENABLED)) ?? false;
        $snapshotEnabled = self::parseBool(getenv(self::ENV_SNAPSHOT_ENABLED)) ?? false;
        $interval = self::parseInt(getenv(self::ENV_CALLSTACK_INTERVAL), self::DEFAULT_CALLSTACK_INTERVAL_MS);
        $snapshotInterval = self::parseInt(
            getenv(self::ENV_SNAPSHOT_SAMPLING_INTERVAL),
            self::DEFAULT_SNAPSHOT_SAMPLING_INTERVAL_MS
        );
        $snapshotProbability = self::parseFloat(
            getenv(self::ENV_SNAPSHOT_SELECTION_PROBABILITY),
            self::DEFAULT_SNAPSHOT_SELECTION_PROBABILITY
        );
        $endpoint = self::resolveEndpoint(
            getenv(self::ENV_LOGS_ENDPOINT)
                ?: getenv(self::ENV_OTLP_LOGS_ENDPOINT)
                ?: getenv(self::ENV_OTLP_ENDPOINT)
                ?: self::DEFAULT_ENDPOINT
        );

        return new self(
            enabled: $enabled,
            snapshotEnabled: $snapshotEnabled,
            callstackIntervalMs: $interval,
            snapshotSamplingIntervalMs: $snapshotInterval,
            snapshotSelectionProbability: $snapshotProbability,
            collectionDurationMs: self::DEFAULT_COLLECTION_DURATION_MS,
            endpoint: $endpoint,
            instrumentationSource: 'continuous',
        );
    }

    private static function parseBool(false|string $value): ?bool
    {
        if ($value === false) {
            return null;
        }

        $value = strtolower(trim($value));
        if ($value === '') {
            return null;
        }

        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    private static function parseInt(false|string $value, int $default): int
    {
        if ($value === false) {
            return $default;
        }

        if (!is_numeric($value)) {
            return $default;
        }

        $intValue = (int) $value;

        return $intValue > 0 ? $intValue : $default;
    }

    private static function parseFloat(false|string $value, float $default): float
    {
        if ($value === false || !is_numeric($value)) {
            return $default;
        }

        return max(0.0, min(1.0, (float) $value));
    }

    private static function resolveEndpoint(string $endpoint): string
    {
        if (str_contains($endpoint, '/v1/logs')) {
            return $endpoint;
        }

        return rtrim($endpoint, '/') . '/v1/logs';
    }
}
