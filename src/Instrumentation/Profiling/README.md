# OpenTelemetry PHP Profiling Auto-Instrumentation

This package provides always-on CPU profiling for PHP using the `ext-excimer` sampling profiler. It emits OTLP Logs with a `pprof-gzip-base64` payload and the Splunk profiling attributes expected by Splunk Observability Cloud.

## Requirements

- PHP 8.1+
- `ext-excimer`
- `ext-opentelemetry`
- `open-telemetry/sdk`
- `open-telemetry/exporter-otlp`

## Installation

```bash
composer require open-telemetry/opentelemetry-auto-profiling
```

## Enable Profiling

Set the profiler env var and ensure auto-instrumentation is enabled:

```bash
export OTEL_PHP_AUTOLOAD_ENABLED=true
export SPLUNK_PROFILER_ENABLED=true
```

## Configuration

- `SPLUNK_PROFILER_ENABLED`
  - Enables profiling when set to `true`.
- `SPLUNK_PROFILER_LOGS_ENDPOINT`
  - Collector endpoint for profiler logs. If not set, falls back to `OTEL_EXPORTER_OTLP_LOGS_ENDPOINT`, then `OTEL_EXPORTER_OTLP_ENDPOINT`, then `http://localhost:4318`.
  - `/v1/logs` is appended if it is not present.
- `SPLUNK_PROFILER_CALL_STACK_INTERVAL`
  - Sampling interval in milliseconds. Default: `1000`.

## Output Format (Splunk Observability Cloud)

Each profile is exported as an OTLP LogRecord with:

- `body`: Base64-encoded, gzip-compressed pprof payload (`pprof-gzip-base64`)
- attributes:
  - `profiling.data.format=pprof-gzip-base64`
  - `profiling.data.type=cpu`
  - `com.splunk.sourcetype=otel.profiling`
  - `profiling.data.total.frame.count=<int>`
  - `profiling.instrumentation.source=continuous`

## Notes

- CPU profiling is supported; heap profiling is not yet implemented.
- Profiling uses a periodic flush every 30 seconds based on the sampling interval.
- If `ext-excimer` is not available, profiling is skipped with a warning.
