# OpenTelemetry PHP Profiling Auto-Instrumentation

This package provides CPU profiling for PHP using the `ext-excimer` sampling profiler. It supports Splunk Observability Cloud AlwaysOn Profiling (`continuous`) and Call Graph Profiling (`snapshot`) by emitting OTLP Logs with a `pprof-gzip-base64` payload and Splunk profiling attributes.

## How This Package Was Created

This package is an experimental contrib auto-instrumentation package added in this prototype fork. It follows the standard OpenTelemetry PHP contrib package pattern:

- `_register.php` is loaded by Composer and registers the instrumentation when enabled.
- `ext-opentelemetry` provides the PHP auto-instrumentation lifecycle.
- `open-telemetry/sdk` and `open-telemetry/exporter-otlp` provide the OTLP Logs export path.
- `ext-excimer` provides CPU stack sampling.

The Splunk-specific profiling behavior was modeled after Splunk's OpenTelemetry distributions for other languages, especially `signalfx/splunk-otel-python`. The PHP implementation uses the same profile log shape and attributes where practical, including `pprof-gzip-base64`, `otel.profiling`, `continuous` and `snapshot` instrumentation sources, and pprof sample labels for trace correlation.

## Differences From Upstream OTel PHP

- This package does not exist in upstream `open-telemetry/opentelemetry-php-contrib` today.
- It is not part of the upstream OpenTelemetry PHP SDK or the native `open-telemetry/opentelemetry-php-instrumentation` extension.
- It depends on `ext-opentelemetry` for auto-instrumentation registration, but profiling itself is performed by `ext-excimer`.
- It exports profile data through OTLP Logs, not spans or metrics.
- It intentionally uses Splunk-specific environment variables and profile attributes because Splunk Observability Cloud expects that profile ingest format.
- Call Graph Profiling is implemented as snapshot profiling for selected PHP requests. In long-running Splunk agents, snapshot profiling is coordinated by span processors and propagators; in this PHP prototype, selection is evaluated during request startup and the profile is flushed on request shutdown.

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

For Call Graph Profiling, enable snapshot profiling as well:

```bash
export OTEL_PHP_AUTOLOAD_ENABLED=true
export SPLUNK_SNAPSHOT_PROFILER_ENABLED=true
export SPLUNK_SNAPSHOT_SELECTION_PROBABILITY=0.01
export SPLUNK_SNAPSHOT_SAMPLING_INTERVAL=10
```

## Configuration

- `SPLUNK_PROFILER_ENABLED`
  - Enables profiling when set to `true`.
- `SPLUNK_PROFILER_LOGS_ENDPOINT`
  - Collector endpoint for profiler logs. If not set, falls back to `OTEL_EXPORTER_OTLP_LOGS_ENDPOINT`, then `OTEL_EXPORTER_OTLP_ENDPOINT`, then `http://localhost:4318`.
  - `/v1/logs` is appended if it is not present.
- `SPLUNK_PROFILER_CALL_STACK_INTERVAL`
  - Sampling interval in milliseconds. Default: `1000`.
- `SPLUNK_SNAPSHOT_PROFILER_ENABLED`
  - Enables Splunk Call Graph Profiling, also called snapshot profiling, when set to `true`.
- `SPLUNK_SNAPSHOT_SELECTION_PROBABILITY`
  - Fraction of requests to snapshot profile. Default: `0.01`. Use `1.0` in a test harness to profile every request.
- `SPLUNK_SNAPSHOT_SAMPLING_INTERVAL`
  - Snapshot sampling interval in milliseconds. Default: `10`.

## Output Format (Splunk Observability Cloud)

Each profile is exported as an OTLP LogRecord with:

- `body`: Base64-encoded, gzip-compressed pprof payload (`pprof-gzip-base64`)
- attributes:
  - `profiling.data.format=pprof-gzip-base64`
  - `profiling.data.type=cpu`
  - `com.splunk.sourcetype=otel.profiling`
  - `profiling.data.total.frame.count=<int>`
  - `profiling.instrumentation.source=continuous` for AlwaysOn profiles
  - `profiling.instrumentation.source=snapshot` for Call Graph profiles

For trace-to-profile correlation, pprof samples include `trace_id` and `span_id` labels when a valid OpenTelemetry span is active. Snapshot-profiled spans are marked with `splunk.snapshot.profiling=true`.

## Notes

- CPU profiling is supported; heap profiling is not yet implemented.
- Profiling uses a periodic flush every 30 seconds based on the sampling interval.
- If `ext-excimer` is not available, profiling is skipped with a warning.
