<?php

declare(strict_types=1);

use Componenta\Number\IntegerMath;
use Componenta\Number\NativeMath;
use Componenta\Number\NativeResultMode;
use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Stdlib\Byte;
use Componenta\Stdlib\BitRate;
use Componenta\Stdlib\ByteUnit;

function requireCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (($argv[1] ?? '') === '--worker') {
    [$variant, $numberRoot, $byteRoot, $opcacheMode, $baselineMode] = array_slice($argv, 2, 5);
    requireCondition(in_array($baselineMode, ['legacy', 'current'], true), 'Invalid baseline mode.');
    $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
    requireCondition((is_array($status) && ($status['opcache_enabled'] ?? false)) === ($opcacheMode === '1'), 'Unexpected worker OPcache mode.');
    $roots = ['Componenta\\Number\\' => $numberRoot . '/src/', 'Componenta\\Stdlib\\' => $byteRoot . '/src/'];
    spl_autoload_register(static function (string $class) use ($roots): void {
        foreach ($roots as $namespace => $root) {
            if (str_starts_with($class, $namespace)) {
                $file = $root . str_replace('\\', '/', substr($class, strlen($namespace))) . '.php';
                if (is_file($file)) {
                    require $file;
                }
                return;
            }
        }
    });
    requireCondition(in_array($variant, ['before', 'after'], true), 'Invalid benchmark variant.');
    $sourceDirectory = DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
    foreach ([IntegerMath::class, NativeMath::class, NumberParser::class, Number::class, NativeResultMode::class] as $class) {
        requireCondition(str_starts_with((new ReflectionClass($class))->getFileName(), $numberRoot . $sourceDirectory), 'Wrong Number source.');
    }
    foreach ([Byte::class, BitRate::class] as $class) {
        requireCondition(str_starts_with((new ReflectionClass($class))->getFileName(), $byteRoot . $sourceDirectory), 'Wrong Byte source.');
    }
    $legacy = $variant === 'before' && $baselineMode === 'legacy';
    $mode = $legacy ? NativeResultMode::Promoting : NativeResultMode::PreferInteger;
    $integerAdd = $legacy
        ? static fn (int $i): int => IntegerMath::checkedAdd(123 + $i, 456)
        : static fn (int $i): int => IntegerMath::add(123 + $i, 456);
    $integerSubtract = $legacy
        ? static fn (int $i): int => IntegerMath::checkedSubtract(123 + $i, 456)
        : static fn (int $i): int => IntegerMath::subtract(123 + $i, 456);
    $integerMultiply = $legacy
        ? static fn (int $i): int => IntegerMath::checkedMultiply(123 + $i, 456)
        : static fn (int $i): int => IntegerMath::multiply(123 + $i, 456);
    $limit = -(float) PHP_INT_MIN;
    $oversized = (string) PHP_INT_MAX . '0';

    $ascending = range(1, 32);
    $descending = range(32, 1);

    // Both variants must return the same values and types. These literal
    // references and exact small-integer identities do not use either kernel.
    $cases = [
        'integer-add-checked' => [$integerAdd, static fn (int $i): int => 579 + $i, 30000],
        'integer-subtract-checked' => [$integerSubtract, static fn (int $i): int => -333 + $i, 30000],
        'integer-multiply-checked' => [$integerMultiply, static fn (int $i): int => 56088 + 456 * $i, 30000],
        'native-add-checked-explicit' => [static fn (int $i): int|float => NativeMath::add(123 + $i, 456, NativeResultMode::Checked), static fn (int $i): int => 579 + $i, 30000],
        'number-add-checked' => [static fn (int $i): int|float => (new Number(123 + $i))->add(456)->value, static fn (int $i): int => 579 + $i, 30000],
        'native-add-prefer-int' => [static fn (int $i): int|float => NativeMath::add(123 + $i, 456, $mode), static fn (int $i): int => 579 + $i, 30000],
        'native-add-mixed-integral' => [static fn (int $i): int|float => NativeMath::add(123 + $i, 456.0, $mode), static fn (int $i): int => 579 + $i, 30000],
        'native-add-mixed-fractional' => [static fn (int $i): int|float => NativeMath::add(123 + $i, 0.25, $mode), static fn (int $i): float => 123.25 + $i, 30000],
        'native-add-overflow' => [static fn (int $i): int|float => NativeMath::add(PHP_INT_MAX - $i, $i + 1, $mode), static fn (int $i): float => $limit, 2000],
        'native-multiply-divide-overflow' => [static fn (int $i): int|float => NativeMath::multiplyDivide(PHP_INT_MAX - $i, 8, 8, $mode), static fn (int $i): int => PHP_INT_MAX - $i, 2000],
        'native-parse-fraction-rejected' => [static fn (int $i): ?int => NumberParser::tryParseInt($i + 0.25), static fn (int $i): ?int => null, 30000],
        'native-parse-integer' => [static fn (int $i): int => NumberParser::parseInt($i), static fn (int $i): int => $i, 30000],
        'parse-decimal-integer' => [static fn (int $i): int => NumberParser::parseInt((string) (12345 + $i)), static fn (int $i): int => 12345 + $i, 30000],
        'parse-integer-overflow-rejected' => [static fn (int $i): ?int => NumberParser::tryParseInt($oversized), static fn (int $i): ?int => null, 30000],
        'byte-increment-mixed' => [static fn (int $i): int|float => Byte::b(123 + $i)->increment(456.0)->value, static fn (int $i): int => 579 + $i, 30000],
        'bitrate-transfer-overflow' => [static fn (int $i): int|float => BitRate::bps(PHP_INT_MAX - $i)->calculateTransferAmount(8)->value, static fn (int $i): int => PHP_INT_MAX - $i, 2000],
        // Only measure conversions on inputs for which the old and new
        // numerical and representation contracts have the same exact answer.
        'byte-factory-si-integer' => [static fn (int $i): int|float => Byte::mb($i + 1)->value, static fn (int $i): int => 1000000 + $i * 1000000, 30000],
        'byte-factory-iec-float' => [static fn (int $i): int|float => Byte::kib($i + 0.125)->value, static fn (int $i): float => 128.0 + 1024.0 * $i, 30000],
        'byte-parse-si-canonical-literal' => [static fn (int $i): int|float => Byte::parse(($i + 1) . '.125 kB'), static fn (int $i): float => 1125.0 + 1000.0 * $i, 10000],
        'byte-parse-si-alias-literal' => [static fn (int $i): int|float => Byte::parse(($i + 1) . '.125 KB'), static fn (int $i): float => 1125.0 + 1000.0 * $i, 10000],
        'byte-parse-iec-literal' => [static fn (int $i): int|float => Byte::parse(($i + 1) . '.125 KiB'), static fn (int $i): float => 1152.0 + 1024.0 * $i, 10000],
        'byte-parse-whole-iec' => [static fn (int $i): int => Byte::parseWholeBytes(($i + 1) . '.125 KiB'), static fn (int $i): int => 1152 + 1024 * $i, 10000],
        'byte-unit-integral-quotient' => [static fn (int $i): int|float => Byte::b(($i + 1) * 1000)->getValue('kB'), static fn (int $i): int => $i + 1, 30000],
        'bitrate-factory-integer' => [static fn (int $i): int|float => BitRate::mbps($i + 1)->value, static fn (int $i): int => 1000000 + $i * 1000000, 30000],
        'bitrate-factory-float' => [static fn (int $i): int|float => BitRate::mbps($i + 0.5)->value, static fn (int $i): float => 500000.0 + 1000000.0 * $i, 30000],
        'bitrate-unit-integral-quotient' => [static fn (int $i): int|float => BitRate::bps(($i + 1) * 8000)->getRateValue(\Componenta\Stdlib\BitRateUnit::KBPS_BYTE), static fn (int $i): int => $i + 1, 30000],
        // Public aggregation with identical simple integer results in both variants.
        'byte-max-32' => [static fn (int $i): int|float => Byte::b($i)->max($ascending)->value, static fn (int $i): int => 32, 4000],
        'bitrate-min-32' => [static fn (int $i): int|float => BitRate::bps($i + 32)->min(...$descending)->value, static fn (int $i): int => 1, 4000],
        'byte-sum-32' => [static fn (int $i): int|float => Byte::sum($ascending)->value, static fn (int $i): int => 528, 4000],
        'bitrate-maximum-32' => [static fn (int $i): int|float => BitRate::maximum($ascending)->value, static fn (int $i): int => 32, 4000],
        // Exactly representable steps: compare like-for-like contracts rather
        // than treating the old prematurely rounded progression as correct.
        'byte-range-integer-64' => [
            static fn (int $i): array => array_map(static fn (Byte $size): int|float => $size->value, Byte::range($i, $i + 63, 1)),
            static fn (int $i): array => range($i, $i + 63),
            128,
        ],
        'byte-range-binary-fraction-65' => [
            static fn (int $i): array => array_map(static fn (Byte $size): int|float => $size->value, Byte::range($i + 0.5, $i + 8.5, 0.125)),
            static fn (int $i): array => array_map(static fn (int $k): float => ($i * 8 + 4 + $k) / 8.0, range(0, 64)),
            128,
        ],
    ];
    if ($baselineMode === 'current') {
        // Measure the public integer-lexeme scaling path independently of
        // fractional/exponent inputs and the native arithmetic factories.
        $cases['byte-parse-int-si'] = [
            static fn (int $i): int|float => Byte::parse((12345 + $i) . ' kB'),
            static fn (int $i): int => (12345 + $i) * 1000, 10000,
        ];
        $cases['byte-parse-int-iec'] = [
            static fn (int $i): int|float => Byte::parse((12345 + $i) . ' KiB'),
            static fn (int $i): int => (12345 + $i) * 1024, 10000,
        ];
        $cases['byte-parse-int-signed'] = [
            static fn (int $i): int|float => Byte::parse('-000' . (12345 + $i) . ' kB'),
            static fn (int $i): int => -(12345 + $i) * 1000, 10000,
        ];
        $cases['byte-parse-whole-int-si'] = [
            static fn (int $i): int => Byte::parseWholeBytes((12345 + $i) . ' kB'),
            static fn (int $i): int => (12345 + $i) * 1000, 10000,
        ];
        $cases['byte-parse-whole-int-iec'] = [
            static fn (int $i): int => Byte::parseWholeBytes((12345 + $i) . ' KiB'),
            static fn (int $i): int => (12345 + $i) * 1024, 10000,
        ];
        $cases['bitrate-parse-int-bit-unit'] = [
            static fn (int $i): int|float => BitRate::parse((12345 + $i) . ' Kbps'),
            static fn (int $i): int => (12345 + $i) * 1000, 10000,
        ];
        $cases['bitrate-parse-int-byte-unit'] = [
            static fn (int $i): int|float => BitRate::parse((12345 + $i) . ' KBps'),
            static fn (int $i): int => (12345 + $i) * 8000, 10000,
        ];

        // Exact fits close to the native limit, an exact binary overflow,
        // and a compensated exponent remain controls for the general path.
        $wide = intdiv(PHP_INT_MAX, 1000);
        $overflowOperand = intdiv(PHP_INT_MAX, 2) + 1;
        $cases['byte-parse-int-wide-fit'] = [
            static fn (int $i): int|float => Byte::parse(($wide - $i) . ' kB'),
            static fn (int $i): int => ($wide - $i) * 1000, 4000,
        ];
        $cases['byte-parse-whole-int-wide-fit'] = [
            static fn (int $i): int => Byte::parseWholeBytes(($wide - $i) . ' kB'),
            static fn (int $i): int => ($wide - $i) * 1000, 4000,
        ];
        $cases['byte-parse-int-overflow'] = [
            static fn (int $i): int|float => Byte::parse($overflowOperand . ' KiB'),
            static fn (int $i): float => 2.0 ** (PHP_INT_SIZE * 8 + 8), 4000,
        ];
        $cases['byte-parse-whole-exponent'] = [
            static fn (int $i): int => Byte::parseWholeBytes((12345 + $i) . 'e-3 kB'),
            static fn (int $i): int => 12345 + $i, 10000,
        ];
        // Public aggregation with exact independent typed expectations.
        $cases['byte-sum-4'] = [
            static fn (int $i): int|float => Byte::sum([$i, 2, 4, 6])->value,
            static fn (int $i): int => $i + 12, 10000,
        ];
        $cases['byte-average-integral-4'] = [
            static fn (int $i): int|float => Byte::average([$i, $i + 2, $i + 4, $i + 6])->value,
            static fn (int $i): int => $i + 3, 10000,
        ];
        $cases['byte-average-fractional-32'] = [
            static fn (int $i): int|float => Byte::average($ascending)->value,
            static fn (int $i): float => 16.5, 4000,
        ];
        $cases['bitrate-average-integral-floats'] = [
            static fn (int $i): int|float => BitRate::average([$i + 2.0, $i + 4.0, $i + 6.0])->value,
            static fn (int $i): int => $i + 4, 8000,
        ];
        $cases['bitrate-average-fractional'] = [
            static fn (int $i): int|float => BitRate::average([$i, $i + 1])->value,
            static fn (int $i): float => $i + 0.5, 8000,
        ];
        $cases['byte-average-exact-overflow'] = [
            static fn (int $i): int|float => Byte::average([PHP_INT_MAX - $i, PHP_INT_MAX - $i])->value,
            static fn (int $i): int => PHP_INT_MAX - $i, 1000,
        ];
        // Both current revisions expose exact decimal metadata. Independent
        // small unit coefficients are representable on either native width.
        $units = [ByteUnit::B, ByteUnit::KB, ByteUnit::MB, ByteUnit::GB, ByteUnit::KIB, ByteUnit::MIB, ByteUnit::GIB];
        $factors = [1, 1000, 1000000, 1000000000, 1024, 1048576, 1073741824];
        $cases['byte-unit-native-metadata'] = [
            static fn (int $i): int|float => $units[$i % 7]->multiplier(),
            static fn (int $i): int => $factors[$i % 7], 30000,
        ];
        $cases['byte-unit-decimal-metadata'] = [
            static fn (int $i): string => $units[$i % 7]->decimalMultiplier(),
            static fn (int $i): string => (string) $factors[$i % 7], 30000,
        ];
        $cases['byte-unit-label-canonical'] = [
            static fn (int $i): string => ByteUnit::fromLabel('KiB')->value,
            static fn (int $i): string => 'KiB', 30000,
        ];
        $cases['byte-unit-label-alias'] = [
            static fn (int $i): string => ByteUnit::fromLabel('KB')->value,
            static fn (int $i): string => 'kB', 30000,
        ];
    }
    $results = [];
    foreach ($cases as $name => [$call, $expected, $iterations]) {
        $values = [];
        for ($i = 0; $i < 32; ++$i) {
            $values[$i] = $expected($i);
            requireCondition($call($i) === $values[$i], "Wrong result or representation: $name / $i.");
        }
        // Identical verification overhead in each measured variant; no
        // repeated expectation computation is charged to the measurement.
        for ($i = 0; $i < min(512, $iterations); ++$i) {
            requireCondition($call($i & 31) === $values[$i & 31], "Warmup failed: $name.");
        }
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            if ($call($i & 31) !== $values[$i & 31]) {
                throw new RuntimeException("Timed operation failed: $name.");
            }
        }
        $results[$name] = ['ns' => (hrtime(true) - $start) / $iterations, 'iterations' => $iterations];
    }
    echo json_encode(['variant' => $variant, 'php' => PHP_VERSION, 'width' => PHP_INT_SIZE, 'opcache' => $opcacheMode, 'baselineMode' => $baselineMode, 'cases' => $results], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
}

$beforeNumber = realpath($argv[1] ?? '');
$beforeByte = realpath($argv[2] ?? '');
$afterNumber = realpath($argv[3] ?? '');
$afterByte = realpath(dirname(__DIR__));
$opcacheMode = $argv[4] ?? '0';
$baselineMode = $argv[5] ?? 'legacy';
requireCondition(in_array($baselineMode, ['legacy', 'current'], true), 'Invalid baseline mode.');
requireCondition(in_array($opcacheMode, ['0', '1'], true), 'Expected OPcache mode 0 or 1.');
requireCondition($beforeNumber !== false && $beforeByte !== false && $afterNumber !== false && $afterByte !== false, 'Pass exact baseline Number, baseline Byte, and candidate Number source directories.');
$sources = ['before' => [$beforeNumber, $beforeByte], 'after' => [$afterNumber, $afterByte]];
$samples = [];
$metadata = null;
for ($round = 0; $round < 7; ++$round) {
    $order = $round % 2 === 0 ? ['before', 'after'] : ['after', 'before'];
    foreach ($order as $variant) {
        [$numberRoot, $byteRoot] = $sources[$variant];
        $process = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=' . $opcacheMode, '-d', 'opcache.file_update_protection=0', '-d', 'opcache.jit=disable', '-d', 'display_errors=stderr', __FILE__, '--worker', $variant, $numberRoot, $byteRoot, $opcacheMode, $baselineMode], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        requireCondition(is_resource($process), 'Cannot launch benchmark worker.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        requireCondition(proc_close($process) === 0 && $error === '', "Worker failed: $error");
        $result = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        requireCondition($result['variant'] === $variant && $result['opcache'] === $opcacheMode && $result['baselineMode'] === $baselineMode, 'Wrong worker variant or mode.');
        $current = [$result['php'], $result['width'], array_keys($result['cases'])];
        $metadata ??= $current;
        requireCondition($metadata === $current, 'Workers disagree on PHP or measured scenarios.');
        foreach ($result['cases'] as $name => $case) {
            $samples[$name][$variant][] = $case['ns'];
        }
    }
}
foreach ($samples as $name => $byVariant) {
    $medians = [];
    foreach ($byVariant as $variant => $values) {
        sort($values, SORT_NUMERIC);
        requireCondition(count($values) === 7, 'Incomplete paired samples.');
        $medians[$variant] = round($values[3], 1);
    }
    // Retain the original ratio-of-medians inputs and additionally
    // report the median of the seven actual same-round relative changes.
    $paired = [];
    foreach ($byVariant['before'] as $round => $before) {
        requireCondition($before > 0, 'Nonpositive baseline timing.');
        $paired[] = 100.0 * ($byVariant['after'][$round] / $before - 1.0);
    }
    sort($paired, SORT_NUMERIC);
    echo 'BENCH ', json_encode([
        'scenario' => $name, 'php' => $metadata[0], 'integerBytes' => $metadata[1], 'opcache' => $opcacheMode === '1', 'rounds' => 7, 'baselineMode' => $baselineMode,
        'medianNs' => $medians, 'rawNs' => $byVariant,
        'pairedMedianPercent' => $paired[3], 'pairedRangePercent' => [$paired[0], $paired[6]],
    ], JSON_THROW_ON_ERROR), PHP_EOL;
}
