<?php

declare(strict_types=1);

use Componenta\Number\NativeMath;
use Componenta\Number\NativeResultMode;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Stdlib\Byte;
use Componenta\Stdlib\ByteUnit;
use Componenta\Stdlib\BitRate;
use Componenta\Stdlib\BitRateUnit;

$numberRoot = realpath($argv[1] ?? '');
$byteRoot = realpath(dirname(__DIR__));
if ($numberRoot === false || $byteRoot === false || !in_array(PHP_INT_SIZE, [4, 8], true)) {
    throw new RuntimeException('Expected exact native source roots.');
}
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
foreach ([NativeMath::class => $numberRoot, Byte::class => $byteRoot, BitRate::class => $byteRoot] as $class => $root) {
    $file = (new ReflectionClass($class))->getFileName();
    if ($file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Unexpected source: ' . $class);
    }
}
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
echo json_encode(['php' => PHP_VERSION, 'width' => PHP_INT_SIZE * 8], JSON_THROW_ON_ERROR), PHP_EOL;

while (($line = fgets(STDIN)) !== false) {
    [$operation, $encoded, $parameter, $preferInteger] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $value = match ($encoded[0]) {
        'i' => (int) $encoded[1],
        'f' => unpack('E', hex2bin($encoded[1]))[1],
        's' => $encoded[1],
    };
    $mode = $preferInteger ? NativeResultMode::PreferInteger : NativeResultMode::Checked;
    try {
        $result = match ($operation) {
            'scale' => NativeMath::scaleByPowerOfTen($value, $parameter, $mode),
            'byte-from' => Byte::from($value, ByteUnit::from($parameter))->value,
            'byte-to' => Byte::b($value)->getValue(ByteUnit::from($parameter)),
            'rate-from' => BitRate::from($value, BitRateUnit::from($parameter))->value,
            'rate-named' => (match ($parameter) {
                'bps' => BitRate::bps($value),
                'Kbps' => BitRate::kbps($value),
                'Mbps' => BitRate::mbps($value),
                'Gbps' => BitRate::gbps($value),
                'Tbps' => BitRate::tbps($value),
                'Bps' => BitRate::bytesPerSecond($value),
                'KBps' => BitRate::kilobytesPerSecond($value),
                'MBps' => BitRate::megabytesPerSecond($value),
                'GBps' => BitRate::gigabytesPerSecond($value),
                'TBps' => BitRate::terabytesPerSecond($value),
            })->value,
            'byte-factor-native' => ByteUnit::from($parameter)->multiplier(),
            'byte-factor-decimal' => ByteUnit::from($parameter)->decimalMultiplier(),
            'rate-factor-native' => BitRateUnit::from($parameter)->bitsFactor(),
            'rate-factor-decimal' => BitRateUnit::from($parameter)->decimalBitsFactor(),
            'rate-to' => BitRate::bps($value)->getRateValue(BitRateUnit::from($parameter)),
            'byte-parse' => Byte::parse($value . ' ' . $parameter),
            'rate-parse' => BitRate::fromHumanReadable($value . ' ' . $parameter)->value,
            'whole-parse' => Byte::parseWholeBytes($value . ' ' . $parameter),
            default => throw new LogicException('Unknown oracle operation.'),
        };
        if (is_int($result)) {
            $actual = ['i', (string) $result];
        } elseif (is_float($result) && is_finite($result)) {
            $actual = ['f', bin2hex(pack('E', $result))];
        } elseif (is_string($result) && in_array($operation, ['byte-factor-decimal', 'rate-factor-decimal'], true)) {
            $actual = ['s', $result];
        } else {
            throw new LogicException('Unexpected result type or nonfinite result.');
        }
    } catch (NumberOverflowException) {
        $actual = ['e', 'overflow'];
    } catch (InvalidArgumentException) {
        $actual = ['e', 'invalid'];
    }

    echo json_encode($actual, JSON_THROW_ON_ERROR), PHP_EOL;
}
