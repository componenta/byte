<?php

declare(strict_types=1);

use Componenta\Stdlib\BitRate;
use Componenta\Stdlib\BitRateUnit;
use Componenta\Stdlib\Byte;

it('orders represented native values without rounding a native integer first', function (): void {
    $limit = -(float) PHP_INT_MIN;
    foreach ([
        [PHP_INT_MAX, $limit, -1],
        [0, -0.0, 0],
        [1, 1.25, -1],
        [2, 1.75, 1],
    ] as [$left, $right, $expected]) {
        expect(Byte::b($left)->compare($right))->toBe($expected)
            ->and(Byte::b($right)->compare($left))->toBe(-$expected)
            ->and(BitRate::bps($left)->compare($right))->toBe($expected)
            ->and(BitRate::bps($right)->compare($left))->toBe(-$expected);
    }

    expect(Byte::b(PHP_INT_MIN)->compare((float) PHP_INT_MIN))->toBe(0);
    if (PHP_INT_SIZE === 8) {
        expect(Byte::b(9007199254740993)->compare(9007199254740992.0))->toBe(1)
            ->and(BitRate::bps(9007199254740993)->compare(9007199254740992.0))->toBe(1);
    }
});

it('preserves the first equal extremum and the selected display unit', function (): void {
    $limit = -(float) PHP_INT_MIN;
    expect(Byte::maximum([PHP_INT_MAX, $limit])->value)->toBe($limit)
        ->and(Byte::minimum([$limit, PHP_INT_MAX])->value)->toBe(PHP_INT_MAX)
        ->and(Byte::maximum([1.0, 1])->value)->toBe(1.0)
        ->and(Byte::minimum([1, 1.0])->value)->toBe(1)
        ->and(Byte::b(1.0)->max([1, 0])->value)->toBe(1.0)
        ->and(Byte::b(1)->min([1.0, 2])->value)->toBe(1);

    $rate = BitRate::bps(PHP_INT_MAX, BitRateUnit::MBPS_BYTE);
    expect($rate->max($limit)->value)->toBe($limit)
        ->and($rate->max($limit)->displayUnit)->toBe(BitRateUnit::MBPS_BYTE)
        ->and(BitRate::minimum([$limit, PHP_INT_MAX])->value)->toBe(PHP_INT_MAX)
        ->and(BitRate::maximum([1.0, 1])->value)->toBe(1.0)
        ->and(BitRate::minimum([1, 1.0])->value)->toBe(1)
        ->and(BitRate::bps(1.0)->max(1, 0)->value)->toBe(1.0);
});

it('validates exact scaled whole bytes before narrowing to an integer', function (): void {
    expect(Byte::parseWholeBytes('1000e-3 B'))->toBe(1)
        ->and(Byte::parseWholeBytes('0.0009765625 KiB'))->toBe(1)
        ->and(Byte::parseWholeBytes(PHP_INT_MAX . '.0 B'))->toBe(PHP_INT_MAX)
        ->and(fn () => Byte::parseWholeBytes(PHP_INT_MAX . '.00001 B'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Byte::parseWholeBytes(PHP_INT_MAX . '0e0 B'))->toThrow(InvalidArgumentException::class);
});
