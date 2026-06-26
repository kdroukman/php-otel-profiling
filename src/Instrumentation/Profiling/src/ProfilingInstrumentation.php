<?php

declare(strict_types=1);

namespace OpenTelemetry\Contrib\Instrumentation\Profiling;

use OpenTelemetry\Contrib\Instrumentation\Profiling\Profiler\ExcimerProfilerRunner;
use OpenTelemetry\Contrib\Instrumentation\Profiling\Profiler\ProfilingLogExporter;
use OpenTelemetry\API\Trace\Span;

final class ProfilingInstrumentation
{
    public const NAME = 'profiling';
    public const INSTRUMENTATION_NAME = 'otel.profiling';
    public const INSTRUMENTATION_VERSION = '0.1.0';

    private static bool $started = false;
    /** @var list<ExcimerProfilerRunner> */
    private static array $runners = [];
    private static bool $snapshotSelected = false;

    public static function isEnabled(): bool
    {
        return ProfilingConfig::isEnabled();
    }

    public static function register(): void
    {
        if (self::$started) {
            return;
        }

        $config = ProfilingConfig::fromEnvironment();
        if ($config->enabled === false && $config->snapshotEnabled === false) {
            return;
        }

        if (extension_loaded('excimer') === false) {
            trigger_error('The excimer extension must be loaded in order to enable OpenTelemetry profiling', E_USER_WARNING);

            return;
        }

        $exporter = new ProfilingLogExporter(
            $config->endpoint,
            self::INSTRUMENTATION_NAME,
            self::INSTRUMENTATION_VERSION,
        );

        if ($config->enabled) {
            self::startRunner($exporter, $config, $config->callstackIntervalMs, 'continuous');
        }

        self::$snapshotSelected = $config->snapshotEnabled && self::shouldSnapshotProfile($config);
        if (self::$snapshotSelected) {
            self::startRunner($exporter, $config, $config->snapshotSamplingIntervalMs, 'snapshot');
        }

        self::$started = true;

        register_shutdown_function(static function () use ($exporter): void {
            if (self::$snapshotSelected) {
                Span::getCurrent()->setAttribute('splunk.snapshot.profiling', true);
            }

            foreach (self::$runners as $runner) {
                $runner->shutdown();
            }

            $exporter->shutdown();
        });
    }

    private static function startRunner(
        ProfilingLogExporter $exporter,
        ProfilingConfig $config,
        int $samplingIntervalMs,
        string $instrumentationSource,
    ): void {
        $runner = new ExcimerProfilerRunner($exporter, $config, $samplingIntervalMs, $instrumentationSource);
        $runner->start();
        self::$runners[] = $runner;
    }

    private static function shouldSnapshotProfile(ProfilingConfig $config): bool
    {
        $volume = self::snapshotVolumeFromBaggage();
        if ($volume === 'highest') {
            return true;
        }
        if ($volume === 'off') {
            return false;
        }

        if ($config->snapshotSelectionProbability <= 0.0) {
            return false;
        }
        if ($config->snapshotSelectionProbability >= 1.0) {
            return true;
        }

        return random_int(1, 1_000_000) <= (int) round($config->snapshotSelectionProbability * 1_000_000);
    }

    private static function snapshotVolumeFromBaggage(): ?string
    {
        $baggage = $_SERVER['HTTP_BAGGAGE'] ?? getenv('OTEL_BAGGAGE');
        if (!is_string($baggage) || $baggage === '') {
            return null;
        }

        foreach (explode(',', $baggage) as $member) {
            [$key, $value] = array_pad(explode('=', trim($member), 2), 2, null);
            if ($key === 'splunk.trace.snapshot.volume' && is_string($value)) {
                return strtolower(trim(explode(';', $value, 2)[0]));
            }
        }

        return null;
    }
}
