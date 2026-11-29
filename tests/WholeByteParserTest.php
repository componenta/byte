<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\Byte;

it('converts exact whole byte counts without floating point rounding', function (int|string $size, int $expected): void {
    expect(Byte::parseWholeBytes($size))->toBe($expected);
})->with([
    [0, 0],
    ['-0.0e99999 MiB', 0],
    ['001', 1],
    ['1.5 KiB', 1536],
    ['.5 KiB', 512],
    ['1.001 kB', 1001],
    ['1 MB', 1_000_000],
    ['1 MiB', 1_048_576],
    ['1e-3 kB', 1],
    ['0.0009765625 KiB', 1],
    ['0.00000095367431640625 MiB', 1],
    [(string) PHP_INT_MAX, PHP_INT_MAX],
    [PHP_INT_MAX . ' B', PHP_INT_MAX],
    [' 1 KB ', 1000],
]);

it('rejects negative fractional overflowing and malformed sizes', function (int|string $size): void {
    expect(fn () => Byte::parseWholeBytes($size))->toThrow(\InvalidArgumentException::class);
})->with([
    [-1], ['-1 B'], ['1.1 B'], ['0.1 KiB'], ['1e-999 B'], ['1e999 B'],
    [PHP_INT_MAX . '0'], [PHP_INT_MAX . '.1 B'], ['9007199254740992.1 B'],
    ['1 mb'], ['1 b'], ['1 Mi'], ['0 invalid'], ['. B'],
    ["1 B\0"], ['1Bextra'], [str_repeat('9', 513)],
]);

it('keeps exact values above binary64 integer precision', function (): void {
    if (PHP_INT_SIZE < 8) {
        $this->markTestSkipped('Requires 64-bit native integers.');
    }
    expect(Byte::parseWholeBytes('9007199254740993 B'))->toBe(9007199254740993)
        ->and(Byte::parseWholeBytes('8796093022208.0009765625 KiB'))->toBe(9007199254740993);
});
