<?php

declare(strict_types=1);

namespace OpenTelemetry\Contrib\Instrumentation\Profiling;

use OpenTelemetry\Contrib\Instrumentation\Profiling\Profiler\ExcimerProfilerRunner;
use OpenTelemetry\Contrib\Instrumentation\Profiling\Profiler\ProfilingLogExporter;

final class ProfilingInstrumentation
{
    public const NAME = 'profiling';
    public const INSTRUMENTATION_NAME = 'otel.profiling';
    public const INSTRUMENTATION_VERSION = '0.1.0';

    private static bool $started = false;
    private static ?ExcimerProfilerRunner $runner = null;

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
        if ($config->enabled === false) {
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
            $config->instrumentationSource,
        );

        $runner = new ExcimerProfilerRunner($exporter, $config);
        $runner->start();

        self::$runner = $runner;
        self::$started = true;

        register_shutdown_function(static function (): void {
            self::$runner?->shutdown();
        });
    }
}
