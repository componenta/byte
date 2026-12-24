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

it('preserves the sign of decimal rate operands and handles a long cancelling exponent', function (): void {
    // Decimal coefficient 10^100000 scaled by 10^-100000 is exactly one.
    // The transfer of one byte at one bit per second takes eight seconds.
    $literal = '1' . str_repeat('0', 100_000) . 'e-100000';
    expect(BitRate::bps(1)->equalTo($literal))->toBeTrue()
        ->and(Byte::b(1)->getTransferTime($literal))->toBe(8.0)
        ->and(BitRate::bps(0)->equalTo('1e-9999'))->toBeTrue()
        ->and(BitRate::bps(0)->equalTo('-0e-9999'))->toBeTrue()
        ->and(fn () => BitRate::bps(0)->equalTo(' -1e-9999 '))->toThrow(InvalidArgumentException::class);
});

it('resolves every supported rate label family without losing the bit or byte symbol', function (): void {
    $labels = [
        'bps' => ['bps', 'bitps', 'bit/s', 'bits/s', 'bitsec', 'bit/sec', 'bits/sec'],
        'Kbps' => ['Kbps', 'kbps', 'kbitps', 'kbit/s', 'kbits/s', 'kilobit/s', 'kilobits/s'],
        'Mbps' => ['Mbps', 'mbps', 'mbitps', 'mbit/s', 'mbits/s', 'megabit/s', 'megabits/s'],
        'Gbps' => ['Gbps', 'gbps', 'gbitps', 'gbit/s', 'gbits/s', 'gigabit/s', 'gigabits/s'],
        'Tbps' => ['Tbps', 'tbps', 'tbitps', 'tbit/s', 'tbits/s', 'terabit/s', 'terabits/s'],
        'Bps' => ['Bps', 'BPS', 'byteps', 'byte/s', 'bytes/s', 'bytesec', 'byte/sec', 'bytes/sec'],
        'KBps' => ['KBps', 'kB/s', 'KB/s', 'kbyte/s', 'kbytes/s', 'kilobyte/s', 'kilobytes/s'],
        'MBps' => ['MBps', 'mB/s', 'MB/s', 'mbyte/s', 'mbytes/s', 'megabyte/s', 'megabytes/s'],
        'GBps' => ['GBps', 'gB/s', 'GB/s', 'gbyte/s', 'gbytes/s', 'gigabyte/s', 'gigabytes/s'],
        'TBps' => ['TBps', 'tB/s', 'TB/s', 'tbyte/s', 'tbytes/s', 'terabyte/s', 'terabytes/s'],
    ];
    foreach ($labels as $canonical => $aliases) {
        $expected = BitRateUnit::from($canonical);
        foreach ($aliases as $alias) {
            expect(BitRateUnit::fromLabel($alias))->toBe($expected)
                ->and(BitRateUnit::fromLabel('  ' . implode('_', str_split($alias)) . '  '))->toBe($expected);
        }
        // Prefix and suffix are case-insensitive; the b/B symbol is not.
        $prefix = substr($canonical, 0, -3);
        $symbol = substr($canonical, -3, 1);
        foreach (array_unique([strtoupper($prefix), strtolower($prefix)]) as $p) {
            foreach (['ps', 'pS', 'Ps', 'PS', '/s', '/S'] as $suffix) {
                expect(BitRateUnit::fromLabel($p . $symbol . $suffix))->toBe($expected);
            }
        }
    }

    expect(BitRateUnit::fromLabel('MEGA-BIT/S'))->toBe(BitRateUnit::MBPS)
        ->and(BitRateUnit::fromLabel('Mega_Bytes/s'))->toBe(BitRateUnit::MBPS_BYTE)
        ->and(BitRateUnit::fromLabel('mB/s'))->toBe(BitRateUnit::MBPS_BYTE)
        ->and(BitRateUnit::fromLabel('Mb/s'))->toBe(BitRateUnit::MBPS);
});

it('rejects unsupported rate labels with the original input in the diagnostic', function (): void {
    foreach (['', 'B', 'bit', 'Mbit', 'PBps', 'KiBps', 'mBps/s', 'GB/', 'kbitsec', 'bytesps', 'kbyteps', "k\tbps", 'bps/s', '/s', 'MB/s/s', 'foo', "Mbps\0"] as $label) {
        expect(fn () => BitRateUnit::fromLabel($label))->toThrow(ValueError::class, "Unknown bit-rate unit label: {$label}");
    }
});

