<?php

declare(strict_types=1);

use OpenTelemetry\SDK\SdkAutoloader;

$autoloadEnabled = getenv('OTEL_PHP_AUTOLOAD_ENABLED');

putenv('OTEL_PHP_AUTOLOAD_ENABLED=false');
$_SERVER['OTEL_PHP_AUTOLOAD_ENABLED'] = 'false';

require __DIR__ . '/vendor/autoload.php';

if ($autoloadEnabled !== false) {
    putenv('OTEL_PHP_AUTOLOAD_ENABLED=' . $autoloadEnabled);
    $_SERVER['OTEL_PHP_AUTOLOAD_ENABLED'] = $autoloadEnabled;
}

if ($autoloadEnabled === 'true') {
    SdkAutoloader::autoload();
}
