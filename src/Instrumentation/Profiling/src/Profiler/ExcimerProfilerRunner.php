<?php

declare(strict_types=1);

namespace OpenTelemetry\Contrib\Instrumentation\Profiling\Profiler;

use ExcimerLog;
use ExcimerProfiler;
use OpenTelemetry\Contrib\Instrumentation\Profiling\Pprof\PprofEncoder;
use OpenTelemetry\Contrib\Instrumentation\Profiling\ProfilingConfig;

final class ExcimerProfilerRunner
{
    private ProfilingLogExporter $exporter;
    private ProfilingConfig $config;
    private ExcimerProfiler $profiler;
    private int $startEpochMs = 0;

    public function __construct(ProfilingLogExporter $exporter, ProfilingConfig $config)
    {
        $this->exporter = $exporter;
        $this->config = $config;
    }

    public function start(): void
    {
        $this->startEpochMs = (int) floor(microtime(true) * 1000);

        $this->profiler = new ExcimerProfiler();
        $this->profiler->setPeriod($this->config->callstackIntervalMs / 1000);

        if (defined('EXCIMER_CPU')) {
            $this->profiler->setEventType(EXCIMER_CPU);
        }

        $maxSamples = max(1, (int) floor($this->config->collectionDurationMs / $this->config->callstackIntervalMs));
        $this->profiler->setFlushCallback(function (ExcimerLog $log): void {
            $this->exportLog($log);
        }, $maxSamples);

        $this->profiler->start();
    }

    public function shutdown(): void
    {
        if (!isset($this->profiler)) {
            return;
        }

        $this->profiler->stop();
        $this->exportLog($this->profiler->flush());
        $this->exporter->shutdown();
    }

    private function exportLog(ExcimerLog $log): void
    {
        if ($log->count() === 0) {
            return;
        }

        $encoded = PprofEncoder::encodeCpuProfile($log, $this->config->callstackIntervalMs, $this->startEpochMs);
        if ($encoded === null) {
            return;
        }

        $this->exporter->exportCpuProfile($encoded['payload'], $encoded['frameCount']);
    }
}
