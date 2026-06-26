# OpenTelemetry php contrib library

![CI Build](https://github.com/open-telemetry/opentelemetry-php-contrib/workflows/PHP%20QA/badge.svg)
[![codecov](https://codecov.io/gh/open-telemetry/opentelemetry-php-contrib/branch/main/graph/badge.svg)](https://codecov.io/gh/open-telemetry/opentelemetry-php-contrib)

## Current Project Status
For more information, please, consult the documentation of the main [OpenTelemetry PHP project][opentelemetry-php].

## Prototype Scope

This repository is a prototype fork of [open-telemetry/opentelemetry-php-contrib][opentelemetry-php-contrib]. It keeps the upstream contrib package layout, but adds an experimental PHP profiling auto-instrumentation package under `src/Instrumentation/Profiling`.

The profiling package was created to test whether PHP can send Splunk Observability Cloud-compatible profiling data through the OpenTelemetry Collector without requiring manual SDK instrumentation in the application. The implementation follows the shape used by Splunk's OpenTelemetry distributions for other languages, especially the Splunk OTel Python profiling implementation, and adapts it to the PHP auto-instrumentation model.

### What Is New In This Fork

- Adds `open-telemetry/opentelemetry-auto-profiling`, a new contrib auto-instrumentation package for PHP profiling.
- Uses `ext-excimer` to sample PHP CPU call stacks.
- Emits profiles as OTLP Logs containing base64-encoded, gzip-compressed `pprof` payloads.
- Supports Splunk AlwaysOn Profiling with `profiling.instrumentation.source=continuous`.
- Supports Splunk Call Graph Profiling with `profiling.instrumentation.source=snapshot`.
- Adds Splunk profile attributes such as `profiling.data.format`, `profiling.data.type`, `com.splunk.sourcetype`, and `profiling.data.total.frame.count`.
- Adds `trace_id` and `span_id` labels to pprof samples when an OpenTelemetry span is active, enabling trace-to-profile correlation.
- Marks snapshot-profiled spans with `splunk.snapshot.profiling=true`.
- Adds a runnable profiling harness in `examples/profiling-harness` for exercising auto-instrumentation, traces, AlwaysOn profiles, and Call Graph profiles.

### Differences From Upstream OpenTelemetry PHP Packages

- Upstream `open-telemetry/opentelemetry-php-contrib` does not currently include a PHP profiling auto-instrumentation package.
- Upstream `open-telemetry/opentelemetry-php-instrumentation` provides the native `ext-opentelemetry` hook mechanism used by auto-instrumentation packages; this fork does not replace that extension.
- This fork depends on both `ext-opentelemetry` for auto-instrumentation lifecycle integration and `ext-excimer` for CPU stack sampling.
- The profiling data is exported through OTLP Logs, not OTLP Traces or Metrics, because Splunk profiling ingest expects pprof payloads on the logs pipeline.
- Several environment variables are Splunk-specific rather than OpenTelemetry specification variables, including `SPLUNK_PROFILER_ENABLED`, `SPLUNK_PROFILER_LOGS_ENDPOINT`, and `SPLUNK_SNAPSHOT_PROFILER_ENABLED`.
- The Call Graph Profiling support is a PHP prototype approximation of Splunk's snapshot profiling model. PHP's request lifecycle means the implementation starts snapshot sampling for selected requests and flushes at request shutdown, rather than using a long-lived background span processor exactly like Java, Python, Node.js, or .NET agents.

This is intentionally not presented as upstream OpenTelemetry specification behavior. It is a prototype package for validating Splunk-compatible profiling semantics in PHP.

## Issues

Issues have been disabled for this repo in order to help maintain consistency between this repo and the main [opentelemetry-php] repo. If you have an issue you'd like to raise about this issue, please use the [OpenTelemetry PHP Issue section](https://github.com/open-telemetry/opentelemetry-php/issues/new/choose). Please prefix the title of the issue with [opentelemetry-php-contrib].

## Installation

### Install individual packages:

(This is the recommended way to install the components)

Refer to the documentation for the individual components on how to install them

- [AWS](/src/Aws/README.md)
- [Symfony SdkBundle](/src/Symfony/README.md)

## Usage/Examples

### Auto-instrumentation

Auto-instrumentation requires the [ext-opentelemetry] PHP extension, and
the installation of one or more packages from [src/Instrumentation](./src/Instrumentation)

#### Profiling (Splunk-compatible)

Profiling uses the `ext-excimer` sampling profiler and exports pprof payloads via OTLP Logs.

1. Install the profiling package:
```
composer require open-telemetry/opentelemetry-auto-profiling
```
2. Ensure extensions are enabled:
- `ext-opentelemetry`
- `ext-excimer`
3. Enable profiling and set the endpoint:
```
export OTEL_PHP_AUTOLOAD_ENABLED=true
export OTEL_SERVICE_NAME=php-profiling-harness
export OTEL_RESOURCE_ATTRIBUTES=service.name=php-profiling-harness,deployment.environment=prototype
export SPLUNK_PROFILER_ENABLED=true
export SPLUNK_PROFILER_LOGS_ENDPOINT=http://3.26.14.72:4318
export SPLUNK_PROFILER_CALL_STACK_INTERVAL=1000
```

For Splunk Call Graph Profiling, also enable snapshot profiling:
```
export SPLUNK_SNAPSHOT_PROFILER_ENABLED=true
export SPLUNK_SNAPSHOT_SELECTION_PROBABILITY=0.01
export SPLUNK_SNAPSHOT_SAMPLING_INTERVAL=10
```

The harness uses `SPLUNK_SNAPSHOT_SELECTION_PROBABILITY=1.0` so every request produces call graph data during local testing.

A runnable profiling test harness is available in [examples/profiling-harness](./examples/profiling-harness/README.md).

### AWS

- You can find examples on how to use the AWS classes in the [examples directory](/examples/aws/README.md).

### Symfony

#### SdkBundle

- The documentation for the Symfony SdkBundle can be found [here](/src/Symfony/README.md).
- An example Symfony application using the SdkBundle can be found [here](https://github.com/opentelemetry-php/otel-sdk-bundle-example-sf5).

### Swoole

- The documentation for the Swoole context can be found [here](/src/Context/Swoole/README.md).

### Yii

- The documentation for Yii framework can be found [here](/src/Instrumentation/Yii/README.md).

## Development

Please, consult the documentation of the main [OpenTelemetry PHP project][opentelemetry-php].

### Subprojects

This repository is organized into multiple separate sub-projects, under `/src`.
Please remember to run all tests as you develop, the makefile supports a `PROJECTS` variable, which corresponds to the path of the project (relative to `src/`), eg

```
$ PROJECT=Symfony PHP_VERSION=8.1 make all
```

<!-- References -->

[opentelemetry-php]: https://github.com/open-telemetry/opentelemetry-php
[opentelemetry-php-contrib]: https://github.com/open-telemetry/opentelemetry-php-contrib
[ext-opentelemetry]: https://pecl.php.net/package/opentelemetry
