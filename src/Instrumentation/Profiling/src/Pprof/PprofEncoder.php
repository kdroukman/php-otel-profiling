<?php

declare(strict_types=1);

namespace OpenTelemetry\Contrib\Instrumentation\Profiling\Pprof;

use ExcimerLog;
use ExcimerLogEntry;

final class PprofEncoder
{
    public static function encodeCpuProfile(
        ExcimerLog $log,
        int $samplingPeriodMs,
        int $startEpochMs,
        ?string $traceId = null,
        ?string $spanId = null,
    ): ?array
    {
        $builder = new PprofBuilder($samplingPeriodMs, $startEpochMs, $traceId, $spanId);

        foreach ($log as $entry) {
            if (!$entry instanceof ExcimerLogEntry) {
                continue;
            }

            $builder->addSample($entry);
        }

        if ($builder->getSampleCount() === 0) {
            return null;
        }

        $payload = $builder->encode();
        $gzipped = gzencode($payload, 9);
        if ($gzipped === false) {
            return null;
        }

        return [
            'payload' => base64_encode($gzipped),
            'frameCount' => $builder->getFrameCount(),
        ];
    }
}

final class PprofBuilder
{
    private PprofStringTable $strings;
    private array $functions = [];
    private array $functionIndex = [];
    private array $locations = [];
    private array $locationIndex = [];
    private array $samples = [];
    private int $frameCount = 0;
    private int $sampleCount = 0;
    private int $samplingPeriodMs;
    private int $startEpochMs;
    private ?string $traceId;
    private ?string $spanId;

    public function __construct(int $samplingPeriodMs, int $startEpochMs, ?string $traceId = null, ?string $spanId = null)
    {
        $this->strings = new PprofStringTable();
        $this->samplingPeriodMs = $samplingPeriodMs;
        $this->startEpochMs = $startEpochMs;
        $this->traceId = $traceId;
        $this->spanId = $spanId;
    }

    public function addSample(ExcimerLogEntry $entry): void
    {
        $frames = $entry->getTrace();
        if ($frames === []) {
            return;
        }

        $timestampMs = $this->startEpochMs + (int) round($entry->getTimestamp() * 1000);
        $labels = [
            [
                'key' => $this->strings->getIndex('source.event.time'),
                'num' => $timestampMs,
            ],
            [
                'key' => $this->strings->getIndex('source.event.period'),
                'num' => $this->samplingPeriodMs,
            ],
            [
                'key' => $this->strings->getIndex('thread.id'),
                'num' => getmypid() ?: 0,
            ],
        ];

        if ($this->traceId !== null && $this->spanId !== null) {
            $labels[] = [
                'key' => $this->strings->getIndex('trace_id'),
                'str' => $this->strings->getIndex($this->traceId),
            ];
            $labels[] = [
                'key' => $this->strings->getIndex('span_id'),
                'str' => $this->strings->getIndex($this->spanId),
            ];
        }

        $locationIds = [];
        foreach ($frames as $frame) {
            if (!is_array($frame)) {
                continue;
            }
            [$file, $function, $line] = $this->normalizeFrame($frame);
            $locationIds[] = $this->getLocationId($file, $function, $line);
        }

        if ($locationIds === []) {
            return;
        }

        $this->frameCount += count($locationIds);
        $this->sampleCount++;
        $this->samples[] = [
            'locationId' => $locationIds,
            'label' => $labels,
            'value' => [],
        ];
    }

    public function getFrameCount(): int
    {
        return $this->frameCount;
    }

    public function getSampleCount(): int
    {
        return $this->sampleCount;
    }

    public function encode(): string
    {
        $profile = '';

        foreach ($this->samples as $sample) {
            $profile .= ProtoWriter::encodeMessageField(2, $this->encodeSample($sample));
        }

        foreach ($this->locations as $location) {
            $profile .= ProtoWriter::encodeMessageField(4, $this->encodeLocation($location));
        }

        foreach ($this->functions as $function) {
            $profile .= ProtoWriter::encodeMessageField(5, $this->encodeFunction($function));
        }

        foreach ($this->strings->all() as $string) {
            $profile .= ProtoWriter::encodeStringField(6, $string);
        }

        return $profile;
    }

    private function normalizeFrame(array $frame): array
    {
        $file = $frame['file'] ?? '';
        $line = isset($frame['line']) ? (int) $frame['line'] : 0;

        $function = $frame['function'] ?? '';
        if (!empty($frame['class']) && $function !== '') {
            $function = $frame['class'] . '::' . $function;
        }

        if ($function === '') {
            $function = '{main}';
        }

        if ($line < 0) {
            $line = 0;
        }

        return [$file, $function, $line];
    }

    private function getFunctionId(string $file, string $function): int
    {
        $key = $file . ':' . $function;
        if (isset($this->functionIndex[$key])) {
            return $this->functionIndex[$key];
        }

        $id = count($this->functions) + 1;
        $this->functionIndex[$key] = $id;
        $this->functions[$id] = [
            'id' => $id,
            'name' => $this->strings->getIndex($function),
            'systemName' => $this->strings->getIndex($function),
            'filename' => $this->strings->getIndex($file),
        ];

        return $id;
    }

    private function getLocationId(string $file, string $function, int $line): int
    {
        $key = $file . ':' . $function . ':' . $line;
        if (isset($this->locationIndex[$key])) {
            return $this->locationIndex[$key];
        }

        $id = count($this->locations) + 1;
        $this->locationIndex[$key] = $id;
        $this->locations[$id] = [
            'id' => $id,
            'line' => [
                [
                    'functionId' => $this->getFunctionId($file, $function),
                    'line' => $line,
                ],
            ],
        ];

        return $id;
    }

    private function encodeSample(array $sample): string
    {
        $data = '';
        $data .= ProtoWriter::encodePackedVarintField(1, $sample['locationId']);

        if (!empty($sample['value'])) {
            $data .= ProtoWriter::encodePackedVarintField(2, $sample['value']);
        }

        foreach ($sample['label'] as $label) {
            $data .= ProtoWriter::encodeMessageField(3, $this->encodeLabel($label));
        }

        return $data;
    }

    private function encodeLocation(array $location): string
    {
        $data = '';
        $data .= ProtoWriter::encodeVarintField(1, $location['id']);

        foreach ($location['line'] as $line) {
            $data .= ProtoWriter::encodeMessageField(4, $this->encodeLine($line));
        }

        return $data;
    }

    private function encodeLine(array $line): string
    {
        $data = '';
        $data .= ProtoWriter::encodeVarintField(1, $line['functionId']);
        $data .= ProtoWriter::encodeVarintField(2, $line['line']);

        return $data;
    }

    private function encodeFunction(array $function): string
    {
        $data = '';
        $data .= ProtoWriter::encodeVarintField(1, $function['id']);
        $data .= ProtoWriter::encodeVarintField(2, $function['name']);
        $data .= ProtoWriter::encodeVarintField(3, $function['systemName']);
        $data .= ProtoWriter::encodeVarintField(4, $function['filename']);

        return $data;
    }

    private function encodeLabel(array $label): string
    {
        $data = '';
        $data .= ProtoWriter::encodeVarintField(1, $label['key']);

        if (array_key_exists('str', $label)) {
            $data .= ProtoWriter::encodeVarintField(2, $label['str']);
        }
        if (array_key_exists('num', $label)) {
            $data .= ProtoWriter::encodeVarintField(3, $label['num']);
        }
        if (array_key_exists('numUnit', $label)) {
            $data .= ProtoWriter::encodeVarintField(4, $label['numUnit']);
        }

        return $data;
    }
}

final class PprofStringTable
{
    private array $strings = [''];
    private array $indexes = ['' => 0];

    public function getIndex(string $value): int
    {
        if (isset($this->indexes[$value])) {
            return $this->indexes[$value];
        }

        $index = count($this->strings);
        $this->strings[] = $value;
        $this->indexes[$value] = $index;

        return $index;
    }

    public function all(): array
    {
        return $this->strings;
    }
}

final class ProtoWriter
{
    public static function encodeVarint(int $value): string
    {
        $bytes = '';
        $value = $value < 0 ? 0 : $value;

        while ($value > 0x7F) {
            $bytes .= chr(($value & 0x7F) | 0x80);
            $value >>= 7;
        }

        $bytes .= chr($value);

        return $bytes;
    }

    public static function encodeVarintField(int $fieldNumber, int $value): string
    {
        return self::encodeTag($fieldNumber, 0) . self::encodeVarint($value);
    }

    public static function encodeStringField(int $fieldNumber, string $value): string
    {
        return self::encodeBytesField($fieldNumber, $value);
    }

    public static function encodeMessageField(int $fieldNumber, string $value): string
    {
        return self::encodeBytesField($fieldNumber, $value);
    }

    public static function encodePackedVarintField(int $fieldNumber, array $values): string
    {
        if ($values === []) {
            return '';
        }

        $packed = '';
        foreach ($values as $value) {
            $packed .= self::encodeVarint((int) $value);
        }

        return self::encodeBytesField($fieldNumber, $packed);
    }

    private static function encodeBytesField(int $fieldNumber, string $value): string
    {
        return self::encodeTag($fieldNumber, 2)
            . self::encodeVarint(strlen($value))
            . $value;
    }

    private static function encodeTag(int $fieldNumber, int $wireType): string
    {
        return self::encodeVarint(($fieldNumber << 3) | $wireType);
    }
}
