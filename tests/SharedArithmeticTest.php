<?php

declare(strict_types=1);

use Componenta\Stdlib\BitRate;
use Componenta\Stdlib\Byte;

it('uses the represented integer before rounding fractional byte and rate arithmetic', function (): void {
    if (PHP_INT_SIZE !== 8) {
        test()->markTestSkipped('Requires odd native integers beyond binary64 precision.');
    }
    $n = 9007199254740993;
    $size = Byte::b($n);
    $rate = BitRate::bps($n);

    expect($size->increment(0.5)->value)->toBe(9007199254740994.0)
        ->and($size->multiply(1.5)->value)->toBe(13510798882111490.0)
        ->and($size->ratio(1.5))->toBe(6004799503160662.0)
        ->and($size->modulo(2.5)->value)->toBe(0.5)
        ->and($rate->increment(0.5)->value)->toBe(9007199254740994.0)
        ->and($rate->multiply(1.5)->value)->toBe(13510798882111490.0)
        ->and($rate->divide(1.5)->value)->toBe(6004799503160662.0)
        ->and($size->getTransferTime(12))->toBe(6004799503160662.0);
});

it('rounds transfer ratios only after applying both dimensions', function (): void {
    expect(BitRate::bps(PHP_INT_MAX)->calculateTransferAmount(8)->value)->toBe(PHP_INT_MAX)
        ->and(BitRate::bps(PHP_FLOAT_MAX)->calculateTransferAmount(8)->value)->toBe(PHP_FLOAT_MAX)
        ->and(Byte::b(PHP_FLOAT_MAX)->getTransferTime(8))->toBe(PHP_FLOAT_MAX)
        ->and(BitRate::bps(3)->calculateTransferAmount(4)->value)->toBe(1.5)
        ->and(BitRate::bps(5)->calculateTransferAmount(0)->value)->toBe(0)
        ->and(Byte::b(3)->getTransferTime(16))->toBe(1.5);
});

it('retains the fractional residual of exact signed cancellation', function (): void {
    $tiny = 2.0 ** -53;
    expect(Byte::sum([1.0, $tiny, -1.0])->value)->toBe($tiny)
        ->and(Byte::average([1.0, $tiny, -1.0])->value)->toBe($tiny / 3)
        ->and(Byte::average([PHP_INT_MAX, PHP_INT_MAX - 2])->value)->toBe(PHP_INT_MAX - 1)
        ->and(BitRate::average([PHP_INT_MAX, PHP_INT_MAX - 2])->value)->toBe(PHP_INT_MAX - 1);
});
