<?php

declare(strict_types=1);

use Componenta\Stdlib\BitRate;
use Componenta\Stdlib\BitRateUnit;
use Componenta\Stdlib\Byte;
use Componenta\Stdlib\ByteUnit;

it('preserves the display unit and value semantics during bandwidth calculations', function (): void {
    $rate = BitRate::mbps(8)->withDisplayUnit(BitRateUnit::MBPS_BYTE);
    $limited = $rate->throttle(0.25);

    expect($rate->toBits())->toBe(8_000_000)
        ->and((string) $rate)->toBe('1 MBps')
        ->and($limited->toBits())->toBe(2_000_000.0)
        ->and($limited->getRateValue(BitRateUnit::MBPS_BYTE))->toBe(0.25)
        ->and($limited->calculateTransferAmount(2)->value)->toBe(500_000)
        ->and($limited->calculateTransferTime('500 kB'))->toBe(2.0)
        ->and($rate->throttle(0.0)->toBits())->toBe(0)
        ->and(fn () => $rate->throttle(NAN))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $rate->throttle(1.01))->toThrow(InvalidArgumentException::class);
});

it('aggregates mixed bit and byte rates with explicit comparison and rounding behavior', function (): void {
    $rates = [BitRate::mbps(2), '1 MB/s', 5_000_000];
    $average = BitRate::average($rates);

    expect(BitRate::sum($rates)->toBits())->toBe(15_000_000)
        ->and($average->toBits())->toBe(5_000_000)
        ->and(BitRate::minimum($rates)->toBits())->toBe(2_000_000)
        ->and(BitRate::maximum($rates)->toBits())->toBe(8_000_000)
        ->and($average->lessThanAll(['1 MB/s', '6 Mbps']))->toBeTrue()
        ->and($average->greaterThanAny(['1 Mbps', '6 Mbps']))->toBeTrue()
        ->and($average->between('5 Mbps', '1 MB/s'))->toBeTrue()
        ->and(BitRate::bps(2.5)->toInt(PHP_ROUND_HALF_EVEN))->toBe(2)
        ->and(BitRate::bps(2.5)->toInt(PHP_ROUND_HALF_UP))->toBe(3)
        ->and(fn () => BitRate::minimum([]))->toThrow(InvalidArgumentException::class);
});

it('displays the same byte quantity in explicit decimal and binary units', function (): void {
    $size = Byte::from(1, ByteUnit::KIB);

    expect($size->to(ByteUnit::KB, precision: 3, delim: ''))->toBe('1.024kB')
        ->and($size->to(ByteUnit::KIB, precision: 0))->toBe('1 KiB')
        ->and($size->toBits())->toBe(8192)
        ->and(Byte::fromBits(8192)->value)->toBe(1024)
        ->and(Byte::fromBits(1)->value)->toBe(0.125);
});

it('reports invalid NaN inputs without emitting PHP warnings', function (): void {
    $rate = BitRate::bps(100);
    set_error_handler(static function (int $severity, string $message): never {
        throw new ErrorException($message, severity: $severity);
    });

    try {
        expect(fn () => BitRate::bps(NAN))->toThrow(InvalidArgumentException::class, 'BitRate value must be >= 0, NAN given.')
            ->and(fn () => $rate->multiply(NAN))->toThrow(InvalidArgumentException::class, 'Multiply factor must be >= 0, NAN given.')
            ->and(fn () => $rate->divide(NAN))->toThrow(InvalidArgumentException::class, 'Divisor must be > 0, NAN given.')
            ->and(fn () => $rate->throttle(NAN))->toThrow(InvalidArgumentException::class, 'Throttle factor must be between 0 and 1, NAN given.')
            ->and(fn () => $rate->compare(NAN))->toThrow(InvalidArgumentException::class, 'BitRate value must be >= 0, NAN given.');
    } finally {
        restore_error_handler();
    }
});

it('uses the exact numeric rate parser for transfer time even with a long cancelling exponent', function (): void {
    // Decimal coefficient 10^100000 scaled by 10^-100000 is exactly one.
    // The transfer of one byte at one bit per second takes eight seconds.
    $literal = '1' . str_repeat('0', 100_000) . 'e-100000';
    expect(BitRate::bps(1)->equalTo($literal))->toBeTrue()
        ->and(Byte::b(1)->getTransferTime($literal))->toBe(8.0);
});
