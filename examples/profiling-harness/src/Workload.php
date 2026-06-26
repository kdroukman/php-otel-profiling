<?php

declare(strict_types=1);

namespace OpenTelemetry\Examples\ProfilingHarness;

use RuntimeException;
use Throwable;

final class Workload
{
    public static function cpu(int $seconds): array
    {
        $until = microtime(true) + $seconds;
        $iterations = 0;
        $checksum = 0;

        while (microtime(true) < $until) {
            $checksum += self::hashBatch($iterations);
            $iterations++;
        }

        return [
            'scenario' => 'cpu',
            'seconds' => $seconds,
            'iterations' => $iterations,
            'checksum' => $checksum,
        ];
    }

    public static function mixed(int $seconds): array
    {
        $until = microtime(true) + $seconds;
        $cycles = 0;
        $checksum = 0;

        while (microtime(true) < $until) {
            $checksum += self::hashBatch($cycles);
            $checksum += self::recursive(12);
            $checksum += count(self::buildAndSortRows(150));
            usleep(25_000);
            $cycles++;
        }

        return [
            'scenario' => 'mixed',
            'seconds' => $seconds,
            'cycles' => $cycles,
            'checksum' => $checksum,
        ];
    }

    public static function recursive(int $depth): int
    {
        if ($depth <= 1) {
            return 1;
        }

        return self::recursive($depth - 1) + self::recursive($depth - 2);
    }

    public static function io(int $seconds): array
    {
        $until = microtime(true) + $seconds;
        $reads = 0;
        $bytes = 0;
        $file = __FILE__;

        while (microtime(true) < $until) {
            $contents = file_get_contents($file);
            $bytes += strlen($contents === false ? '' : $contents);
            usleep(50_000);
            $reads++;
        }

        return [
            'scenario' => 'io',
            'seconds' => $seconds,
            'reads' => $reads,
            'bytes' => $bytes,
        ];
    }

    public static function exceptions(int $count): array
    {
        $caught = 0;

        for ($i = 0; $i < $count; $i++) {
            try {
                self::throwNested($i);
            } catch (Throwable) {
                $caught++;
            }
        }

        return [
            'scenario' => 'error',
            'attempted' => $count,
            'caught' => $caught,
        ];
    }

    private static function hashBatch(int $seed): int
    {
        $value = (string) $seed;

        for ($i = 0; $i < 300; $i++) {
            $value = hash('sha256', $value . ':' . $i);
        }

        return hexdec(substr($value, 0, 6));
    }

    private static function buildAndSortRows(int $count): array
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                'id' => $i,
                'score' => crc32((string) ($count - $i)),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $a['score'] <=> $b['score']);

        return $rows;
    }

    private static function throwNested(int $value): never
    {
        self::throwLeaf($value);
    }

    private static function throwLeaf(int $value): never
    {
        throw new RuntimeException('Harness exception ' . $value);
    }
}
