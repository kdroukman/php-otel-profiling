<?php

declare(strict_types=1);

namespace OpenTelemetry\Contrib\Instrumentation\Profiling\Profiler;

use OpenTelemetry\API\Logs\LogRecord;
use OpenTelemetry\Contrib\Otlp\LogsExporter;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScopeFactory;
use OpenTelemetry\SDK\Logs\LoggerProvider;
use OpenTelemetry\SDK\Logs\Processor\SimpleLogRecordProcessor;

final class ProfilingLogExporter
{
    private LoggerProvider $loggerProvider;
    private $logger;
    private string $instrumentationSource;

    public function __construct(
        string $endpoint,
        string $instrumentationName,
        string $instrumentationVersion,
        string $instrumentationSource,
    ) {
        $transport = (new OtlpHttpTransportFactory())->create($endpoint, 'application/x-protobuf');
        $exporter = new LogsExporter($transport);

        $this->loggerProvider = new LoggerProvider(
            new SimpleLogRecordProcessor($exporter),
            new InstrumentationScopeFactory(Attributes::factory())
        );
        $this->logger = $this->loggerProvider->getLogger($instrumentationName, $instrumentationVersion);
        $this->instrumentationSource = $instrumentationSource;
    }

    public function exportCpuProfile(string $payloadBase64, int $frameCount): void
    {
        $record = new LogRecord($payloadBase64);
        $record->setAttribute('profiling.data.format', 'pprof-gzip-base64');
        $record->setAttribute('profiling.data.type', 'cpu');
        $record->setAttribute('com.splunk.sourcetype', 'otel.profiling');
        $record->setAttribute('profiling.data.total.frame.count', $frameCount);
        $record->setAttribute('profiling.instrumentation.source', $this->instrumentationSource);

        $this->logger->emit($record);
    }

    public function shutdown(): void
    {
        $this->loggerProvider->shutdown();
    }
}
