# PHP Profiling Harness

This is a small PHP application for exercising the profiling auto-instrumentation.
It creates predictable CPU-heavy, recursive, IO-like, and exception-heavy call stacks
so exported profiles are easier to inspect in Splunk Observability Cloud.

The application does not configure the OpenTelemetry SDK manually. Start it with
the OpenTelemetry PHP extension and Composer autoloading enabled, and the agent
will initialize from environment variables.

## Requirements

- PHP 8.1+
- Composer dependencies installed for this harness
- `ext-opentelemetry`
- `ext-excimer`
- An OpenTelemetry Collector or Splunk ingest endpoint that accepts OTLP Logs

The current collector endpoint for this harness is:

```bash
http://3.26.14.72:4318
```

## Run The Web Harness

From the repository root:

```bash
cd examples/profiling-harness
composer install
cp .env.example .env
set -a
. ./.env
set +a

php -d variables_order=EGPCS \
    -d max_execution_time=0 \
    -d auto_prepend_file=bootstrap.php \
    -S 127.0.0.1:8088 public/index.php
```

Then exercise the app:

```bash
curl 'http://127.0.0.1:8088/cpu?seconds=8'
curl 'http://127.0.0.1:8088/mixed?seconds=10'
curl 'http://127.0.0.1:8088/recursive?depth=18'
curl 'http://127.0.0.1:8088/error'
```

## Run The CLI Harness

```bash
cd examples/profiling-harness
cp .env.example .env
set -a
. ./.env
set +a

php -d auto_prepend_file=bootstrap.php bin/harness.php mixed --seconds=20
```

Available scenarios:

- `cpu`
- `mixed`
- `recursive`
- `io`
- `error`

## Collector Config

The root repository includes `files/collector/otel-collector-config.yml`.
Start your collector with an OTLP HTTP receiver on port `4318`. The harness env
points traces and profiling logs at `http://3.26.14.72:4318`.

For short local tests, use a low `SPLUNK_PROFILER_CALL_STACK_INTERVAL` such as
`10` so the profiler captures enough samples quickly.

Call Graph Profiling is enabled in `.env.example` with
`SPLUNK_SNAPSHOT_SELECTION_PROBABILITY=1.0` so every harness request is selected
for snapshot profiling. That makes validation deterministic. For production-like
testing, reduce it to `0.01`.

## Agent Configuration

The harness uses these key environment variables from `.env.example`:

- `OTEL_PHP_AUTOLOAD_ENABLED=true`
- `OTEL_PHP_EXPERIMENTAL_AUTO_ROOT_SPAN=true`
- `OTEL_SERVICE_NAME=php-profiling-harness`
- `OTEL_RESOURCE_ATTRIBUTES=service.name=php-profiling-harness,deployment.environment=prototype`
- `OTEL_TRACES_EXPORTER=otlp`
- `OTEL_EXPORTER_OTLP_ENDPOINT=http://3.26.14.72:4318`
- `SPLUNK_PROFILER_ENABLED=true`
- `SPLUNK_PROFILER_LOGS_ENDPOINT=http://3.26.14.72:4318`
- `SPLUNK_SNAPSHOT_PROFILER_ENABLED=true`
- `SPLUNK_SNAPSHOT_SELECTION_PROBABILITY=1.0`
- `SPLUNK_SNAPSHOT_SAMPLING_INTERVAL=10`
