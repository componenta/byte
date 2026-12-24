<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Internal;

use Closure;
use Componenta\Stdlib\Byte;
use Generator;
use InvalidArgumentException;

/** @internal Shared operations on size and transfer-rate operands. */
final class QuantityOperands
{
    private function __construct() {}

    /** Match numeric strings' ASCII whitespace without discarding NUL bytes. */
    public static function trimWhitespace(string $value): string
    {
        return trim($value, " \t\r\n\v\f");
    }

    /**
     * Validate every range, including those after a decisive result.
     *
     * @template T
     * @param array<array{T, T}> $ranges
     * @param Closure(T, T): bool $between
     */
    public static function inRanges(array $ranges, Closure $between, string $mode): bool
    {
        return self::matches($ranges, static function ($range) use ($between): bool {
            self::validateRange($range);
            return $between($range[0], $range[1]);
        }, $mode);
    }

    /**
     * Visit every operand so a match cannot hide a later parse error.
     *
     * @template T
     * @param array<T> $values
     * @param callable(T): bool $predicate
     */
    public static function matches(array $values, callable $predicate, string $mode): bool
    {
        $any = false;
        $all = true;
        foreach ($values as $value) {
            if ($predicate($value)) {
                $any = true;
            } else {
                $all = false;
            }
        }

        return match ($mode) {
            Byte::MODE_ANY => $any,
            Byte::MODE_ALL => $all,
            default => throw new InvalidArgumentException("Invalid mode: $mode"),
        };
    }

    private static function validateRange(mixed $range): void
    {
        if (!is_array($range) || !array_is_list($range) || count($range) !== 2) {
            throw new InvalidArgumentException('Each range must be a two-element array [min, max].');
        }
    }

    /**
     * Resolve operands in input order without allocating a second array.
     * An initial value, when supplied, participates before every operand.
     *
     * @template T
     * @param array<T> $operands
     * @param Closure(T): (int|float) $parse
     * @return Generator<int, int|float>
     */
    public static function numbers(array $operands, Closure $parse, int|float|null $initial = null): Generator
    {
        if ($initial !== null) {
            yield $initial;
        }

        foreach ($operands as $operand) {
            yield $parse($operand);
        }
    }
}
