<?php

declare(strict_types=1);

use Componenta\Number\IntegerMath;
use Componenta\Number\NativeMath;
use Componenta\Number\NativeResultMode;
use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Stdlib\Byte;
use Componenta\Stdlib\BitRate;

function requireCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (($argv[1] ?? '') === '--worker') {
    [$variant, $numberRoot, $byteRoot] = array_slice($argv, 2, 3);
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
    foreach ([IntegerMath::class, NativeMath::class, NumberParser::class, Number::class, NativeResultMode::class] as $class) {
        requireCondition(str_starts_with((new ReflectionClass($class))->getFileName(), $numberRoot . '/src/'), 'Wrong Number source.');
    }
    foreach ([Byte::class, BitRate::class] as $class) {
        requireCondition(str_starts_with((new ReflectionClass($class))->getFileName(), $byteRoot . '/src/'), 'Wrong Byte source.');
    }
    $mode = $variant === 'before' ? NativeResultMode::Promoting : NativeResultMode::PreferInteger;
    $integerAdd = $variant === 'before'
        ? static fn (int $i): int => IntegerMath::checkedAdd(123 + $i, 456)
        : static fn (int $i): int => IntegerMath::add(123 + $i, 456);
    $limit = -(float) PHP_INT_MIN;
    $oversized = (string) PHP_INT_MAX . '0';

    // Both variants must return the same values and types. These literal
    // references and exact small-integer identities do not use either kernel.
    $cases = [
        'integer-add-checked' => [$integerAdd, static fn (int $i): int => 579 + $i, 30000],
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
    ];
    $results = [];
    foreach ($cases as $name => [$call, $expected, $iterations]) {
        $values = [];
        for ($i = 0; $i < 32; ++$i) {
            $values[$i] = $expected($i);
            requireCondition($call($i) === $values[$i], "Wrong result or representation: $name / $i.");
        }
        // Identical verification overhead in each measured variant; no
        // repeated expectation computation is charged to the measurement.
        for ($i = 0; $i < 512; ++$i) {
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
    echo json_encode(['variant' => $variant, 'php' => PHP_VERSION, 'width' => PHP_INT_SIZE, 'cases' => $results], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
}

$beforeNumber = realpath($argv[1] ?? '');
$beforeByte = realpath($argv[2] ?? '');
$afterNumber = realpath($argv[3] ?? '');
$afterByte = realpath(dirname(__DIR__));
requireCondition($beforeNumber !== false && $beforeByte !== false && $afterNumber !== false && $afterByte !== false, 'Pass exact baseline Number, baseline Byte, and candidate Number source directories.');
$sources = ['before' => [$beforeNumber, $beforeByte], 'after' => [$afterNumber, $afterByte]];
$samples = [];
$metadata = null;
for ($round = 0; $round < 7; ++$round) {
    $order = $round % 2 === 0 ? ['before', 'after'] : ['after', 'before'];
    foreach ($order as $variant) {
        [$numberRoot, $byteRoot] = $sources[$variant];
        $process = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'display_errors=stderr', __FILE__, '--worker', $variant, $numberRoot, $byteRoot], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        requireCondition(is_resource($process), 'Cannot launch benchmark worker.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        requireCondition(proc_close($process) === 0 && $error === '', "Worker failed: $error");
        $result = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        requireCondition($result['variant'] === $variant, 'Wrong worker variant.');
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
    echo 'BENCH ', json_encode([
        'scenario' => $name, 'php' => $metadata[0], 'integerBytes' => $metadata[1], 'rounds' => 7,
        'medianNs' => $medians, 'rawNs' => $byVariant,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
}
