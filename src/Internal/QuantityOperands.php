<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Internal;

use Closure;
use Generator;

/** @internal Adapts quantity operands to Number's iterable aggregate contract. */
final class QuantityOperands
{
    private function __construct() {}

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
