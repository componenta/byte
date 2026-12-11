<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;

/** @internal Shared bounded range generation for finite quantities. */
final class NumericRange
{
    private function __construct() {}

    /** @return \Generator<int, int|float> */
    public static function values(int|float $start, int|float $end, int|float $step, int $limit): \Generator
    {
        if (NumericComparator::compareNative($start, $end) > 0 || $step <= 0) {
            throw new \InvalidArgumentException('Expected an ascending range and a positive step.');
        }

        // Integral mixed operands can be computed exactly, even above 2^53.
        // Preserve the floating-point path when all operands are floats or
        // when any operand is not representable as a PHP integer.
        if (is_int($start) || is_int($end) || is_int($step)) {
            $integerStart = NumberParser::tryParseInt($start) ?? $start;
            $integerEnd = NumberParser::tryParseInt($end) ?? $end;
            $integerStep = NumberParser::tryParseInt($step) ?? $step;
            if (is_int($integerStart) && is_int($integerEnd) && is_int($integerStep)) {
                $start = $integerStart;
                $end = $integerEnd;
                $step = $integerStep;
            }
        }

        $integerRange = is_int($start) && is_int($end) && is_int($step);
        if ($integerRange) {
            $tooLong = self::integerRangeExceedsLimit($start, $end, $step, $limit);
        } else {
            $distance = $end - $start;
            $estimate = is_finite($distance)
                ? $distance / $step
                : $end / $step - $start / $step;
            $tooLong = !is_finite($estimate) || $estimate >= $limit;
        }

        // Reject enormous requests before allocating objects. The loop enforces
        // the exact limit independently of floating-point estimate error.
        if ($tooLong) {
            throw new \InvalidArgumentException('Range exceeds the maximum number of elements.');
        }

        $current = $start;
        for ($i = 0; ; ++$i) {
            if ($i >= $limit) {
                throw new \InvalidArgumentException('Range exceeds the maximum number of elements.');
            }

            yield $current;
            if (NumericComparator::compareNative($current, $end) === 0) {
                return;
            }

            if ($integerRange) {
                // Never let an intermediate multiplication overflow and round.
                if ($current > PHP_INT_MAX - $step) {
                    return;
                }
                $next = $current + $step;
            } else {
                $offset = ($i + 1) * $step;
                $next = is_finite($offset) ? $start + $offset : ($start / $step + $i + 1) * $step;
            }

            if (!is_finite($next) || NumericComparator::compareNative($next, $end) > 0) {
                return;
            }
            if (NumericComparator::compareNative($next, $current) <= 0) {
                throw new \InvalidArgumentException('Range step is smaller than numeric precision.');
            }
            $current = $next;
        }
    }

    private static function integerRangeExceedsLimit(int $start, int $end, int $step, int $limit): bool
    {
        if ($start >= 0 || $end <= PHP_INT_MAX + $start) {
            return intdiv($end - $start, $step) >= $limit;
        }

        // The span crosses zero. Count whole steps on each side before combining remainders.
        $wholeSteps = intdiv($end, $step) - intdiv($start, $step);

        return $wholeSteps >= $limit
            || ($wholeSteps === $limit - 1 && $end % $step >= $step + $start % $step);
    }
}
