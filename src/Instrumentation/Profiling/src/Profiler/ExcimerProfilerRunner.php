<?php

declare(strict_types=1);

namespace OpenTelemetry\Contrib\Instrumentation\Profiling\Profiler;

use ExcimerLog;
use ExcimerProfiler;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\Contrib\Instrumentation\Profiling\Pprof\PprofEncoder;
use OpenTelemetry\Contrib\Instrumentation\Profiling\ProfilingConfig;

final class ExcimerProfilerRunner
{
    private ProfilingLogExporter $exporter;
    private ProfilingConfig $config;
    private ExcimerProfiler $profiler;
    private int $startEpochMs = 0;
    private int $samplingIntervalMs;
    private string $instrumentationSource;

    public function __construct(
        ProfilingLogExporter $exporter,
        ProfilingConfig $config,
        ?int $samplingIntervalMs = null,
        string $instrumentationSource = 'continuous',
    )
    {
        $this->exporter = $exporter;
        $this->config = $config;
        $this->samplingIntervalMs = $samplingIntervalMs ?? $config->callstackIntervalMs;
        $this->instrumentationSource = $instrumentationSource;
    }

    public function start(): void
    {
        $this->startEpochMs = (int) floor(microtime(true) * 1000);

        $this->profiler = new ExcimerProfiler();
        $this->profiler->setPeriod($this->samplingIntervalMs / 1000);

        if (defined('EXCIMER_CPU')) {
            $this->profiler->setEventType(EXCIMER_CPU);
        }

        $maxSamples = max(1, (int) floor($this->config->collectionDurationMs / $this->samplingIntervalMs));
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
    }

    private function exportLog(ExcimerLog $log): void
    {
        if ($log->count() === 0) {
            return;
        }

        $spanContext = Span::getCurrent()->getContext();
        $traceId = $spanContext->isValid() ? $spanContext->getTraceId() : null;
        $spanId = $spanContext->isValid() ? $spanContext->getSpanId() : null;

        $encoded = PprofEncoder::encodeCpuProfile(
            $log,
            $this->samplingIntervalMs,
            $this->startEpochMs,
            $traceId,
            $spanId,
        );
        if ($encoded === null) {
            return;
        }

        $this->exporter->exportCpuProfile($encoded['payload'], $encoded['frameCount'], $this->instrumentationSource);
    }
}
