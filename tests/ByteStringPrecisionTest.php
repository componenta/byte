<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\BitRate;
use Componenta\Stdlib\BitRateUnit;
use Componenta\Stdlib\Byte;

it('rounds decimal SI size literals once and keeps floating-point values', function (string $literal, float $bytes): void {
    expect(Byte::fromHumanReadable($literal)->value)->toBe($bytes)
        ->and(Byte::parse($literal))->toBe($bytes);
})->with([
    ['1.001 kB', 1001.0],
    ['-1.001 kB', -1001.0],
    ['9007199254740.802 kB', 9007199254740802.0],
    ['+0.001 KB', 1.0],
    ['.0001 kB', 0.1],
    ['1. MB', 1_000_000.0],
]);

it('retains the numeric, scientific and binary unit value types', function (): void {
    expect(Byte::parse(1001))->toBe(1001)
        ->and(Byte::parse(1001.0))->toBe(1001.0)
        ->and(Byte::parse('1001'))->toBe(1001)
        ->and(Byte::parse('1001 B'))->toBe(1001)
        ->and(Byte::parse('1001.0 B'))->toBe(1001.0)
        ->and(Byte::parse('1e3 B'))->toBe(1000.0)
        ->and(Byte::parse('1.5e1 kB'))->toBe(15_000.0)
        ->and(fdiv(1.0, Byte::parse('-0.0 kB')))->toBe(INF)
        ->and(Byte::parse('1.5 KiB'))->toBe(1536.0)
        ->and(Byte::parse('1 KiB'))->toBe(1024)
        ->and(fn () => Byte::parse("1 KiB\0"))->toThrow(\InvalidArgumentException::class)
        ->and(Byte::parse("\f1 KiB\f"))->toBe(1024);
});

it('retains exact native integers above binary64 precision when a unit is present', function (): void {
    expect(Byte::fromHumanReadable('9007199254740993 B')->value)->toBe(9007199254740993)
        ->and(Byte::fromHumanReadable('9007199254741 kB')->value)->toBe(9007199254741000)
        ->and(Byte::fromHumanReadable(PHP_INT_MIN . ' B')->value)->toBe(PHP_INT_MIN)
        ->and(Byte::parseWholeBytes('9.007199254740993e12 kB'))->toBe(9007199254740993);
})->skip(PHP_INT_SIZE !== 8, 'Requires native 64-bit integers.');

it('reports an invalid NaN display rate without PHP diagnostics', function (): void {
    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, severity: $severity);
    });

    try {
        expect(fn () => BitRateUnit::bestFit(NAN))
            ->toThrow(\InvalidArgumentException::class, 'Bit-rate value must be >= 0, NAN given.');
    } finally {
        restore_error_handler();
    }
});

it('scales decimal transfer-rate literals before rounding to binary64', function (string $literal, float $bits): void {
    // 1.001 * 1000 = 1001 and 1.001 * 8000 = 8008 exactly in decimal.
    // The large reference is also an exactly representable binary64 integer.
    expect(BitRate::fromHumanReadable($literal)->value)->toBe($bits);
})->with([
    ['1.001 Kbps', 1001.0],
    ['1.001 KBps', 8008.0],
    ['1.001e0 Kbps', 1001.0],
    ['9007199254740.802 Kbps', 9007199254740802.0],
]);

it('scales byte literals before narrowing decimal and scientific operands', function (): void {
    // Decimal multiplication, not a pre-rounded binary64 operand.
    expect(Byte::parse('1.001e0 kB'))->toBe(1001.0)
        ->and(Byte::parse('1e-330 YiB'))->toBe(1.2089258196146292e-306);
});

it('rounds unit quotients from the original native integer', function (): void {
    // Exact rational references, rounded once to nearest binary64:
    // 9007199254740995 / 1000, and the same numerator / 8000.
    $size = Byte::b(9007199254740995);
    $rate = BitRate::bps(9007199254740995);
    expect($size->getValue('kB'))->toBe(9007199254740.994)
        ->and($rate->getRateValue(BitRateUnit::KBPS_BYTE))->toBe(1125899906842.6243);
})->skip(PHP_INT_SIZE !== 8, 'Requires native 64-bit integers.');

it('rounds each quantity progression from its exact represented start and step', function (): void {
    // Independent Python Fraction(start) + i * Fraction(step), rounded once.
    $sizes = Byte::range(-0.3, 0.3, 0.1);
    expect(array_map(static fn (Byte $size): string => bin2hex(pack('E', $size->value)), $sizes))->toBe([
        'bfd3333333333333', 'bfc9999999999999', 'bfb9999999999998',
        '3c80000000000000', '3fb999999999999c', '3fc999999999999b',
    ]);
    $rates = BitRate::range(1.0, 2.0, 0.1, BitRateUnit::KBPS_BYTE);
    expect($rates[7]->value)->toBe(1.7)
        ->and($rates[9]->value)->toBe(1.9000000000000001)
        ->and(count($rates))->toBe(11)
        ->and($rates[9]->displayUnit)->toBe(BitRateUnit::KBPS_BYTE);
});

it('uses the exact SI yottabyte factor for native numeric conversions', function (): void {
    // Independent rational references: 9 * 10^24 and 1 / 10^24.
    expect(bin2hex(pack('E', Byte::yb(9)->value)))->toBe('451dc74be914d16b')
        ->and(bin2hex(pack('E', Byte::yb(9.0)->value)))->toBe('451dc74be914d16b')
        ->and(bin2hex(pack('E', Byte::b(1)->getValue('YB'))))->toBe('3af357c299a88ea7')
        ->and(bin2hex(pack('E', Byte::b(1.0)->getValue('YB'))))->toBe('3af357c299a88ea7');
});

it('preserves integer and floating zero across every quantity unit', function (): void {
    foreach (\Componenta\Stdlib\ByteUnit::cases() as $unit) {
        expect(Byte::from(0, $unit)->value)->toBe(0)
            ->and(Byte::b(0)->getValue($unit))->toBe(0)
            ->and(Byte::b(0)->getValue($unit, -3))->toBe(0)
            ->and(Byte::from(0.0, $unit)->value)->toBe(0.0)
            ->and(Byte::b(0.0)->getValue($unit))->toBe(0.0);
    }
    foreach (BitRateUnit::cases() as $unit) {
        expect(BitRate::from(0, $unit)->value)->toBe(0)
            ->and(BitRate::bps(0)->getRateValue($unit))->toBe(0)
            ->and(BitRate::bps(0)->getRateValue($unit, -3))->toBe(0)
            ->and(BitRate::from(0.0, $unit)->value)->toBe(0.0)
            ->and(BitRate::bps(0.0)->getRateValue($unit))->toBe(0.0)
            ->and(bin2hex(pack('E', BitRate::from(-0.0, $unit)->value)))->toBe('8000000000000000')
            ->and(bin2hex(pack('E', BitRate::bps(-0.0)->getRateValue($unit))))->toBe('8000000000000000');
    }
});

it('preserves rate factory domain validation and explicit display units', function (): void {
    foreach (BitRateUnit::cases() as $unit) {
        expect(fn () => BitRate::from(-1, $unit))->toThrow(\InvalidArgumentException::class)
            ->and(fn () => BitRate::from(-5e-324, $unit))->toThrow(\InvalidArgumentException::class)
            ->and(fn () => BitRate::from(INF, $unit))->toThrow(\InvalidArgumentException::class)
            ->and(fn () => BitRate::from(NAN, $unit))->toThrow(\InvalidArgumentException::class);
    }
    expect(BitRate::mbps(2, BitRateUnit::BPS_BYTE)->value)->toBe(2000000)
        ->and(BitRate::mbps(2, BitRateUnit::BPS_BYTE)->displayUnit)->toBe(BitRateUnit::BPS_BYTE)
        ->and(BitRate::megabytesPerSecond(0.5)->value)->toBe(4000000.0)
        ->and(fn () => BitRate::mbps(PHP_FLOAT_MAX))->toThrow(\InvalidArgumentException::class);
});

it('uses the named rate factory display default when an optional unit is null', function (): void {
    // Literal factors and default display units are independent of factory
    // implementation and of BitRateUnit::bitsFactor().
    foreach ([
        ['bps', BitRateUnit::BPS, 2],
        ['kbps', BitRateUnit::KBPS, 2_000],
        ['mbps', BitRateUnit::MBPS, 2_000_000],
        ['gbps', BitRateUnit::GBPS, 2_000_000_000],
        ['tbps', BitRateUnit::TBPS, 2_000_000_000_000],
        ['bytesPerSecond', BitRateUnit::BPS_BYTE, 16],
        ['kilobytesPerSecond', BitRateUnit::KBPS_BYTE, 16_000],
        ['megabytesPerSecond', BitRateUnit::MBPS_BYTE, 16_000_000],
        ['gigabytesPerSecond', BitRateUnit::GBPS_BYTE, 16_000_000_000],
        ['terabytesPerSecond', BitRateUnit::TBPS_BYTE, 16_000_000_000_000],
    ] as [$factory, $unit, $expected]) {
        $default = BitRate::$factory(2);
        $implicit = BitRate::$factory(2, null);
        $explicit = BitRate::$factory(2, BitRateUnit::BPS_BYTE);
        expect($default->value)->toBe($expected)
            ->and($default->displayUnit)->toBe($unit)
            ->and($implicit->value)->toBe($expected)
            ->and($implicit->displayUnit)->toBe($unit)
            ->and($explicit->value)->toBe($expected)
            ->and($explicit->displayUnit)->toBe(BitRateUnit::BPS_BYTE);
    }

    $raw = BitRate::bps(2, BitRateUnit::MBPS);
    expect($raw->toBits())->toBe(2)
        ->and($raw->displayUnit)->toBe(BitRateUnit::MBPS);
});
