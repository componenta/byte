<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Componenta\Number\Exception\InvalidNumberException;
use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\FloatMath;
use Componenta\Number\IntegerMath;
use Componenta\Number\NativeMath;
use Componenta\Number\NativeResultMode;
use Componenta\Number\NumericAggregate;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Number\NumericSequence;

/**
 * Represents a data-transfer rate.
 *
 * Invariants:
 *  - {@see $value} is always in **bits per second** and always >= 0.
 *  - Immutable: every operation returns a new instance.
 *
 * All public entry points are named factory methods. The constructor is
 * private to prevent leaking the internal $isBits parsing detail.
 *
 * Dependencies: {@see BitRateUnit}, {@see Byte}.
 */
final class BitRate implements \Stringable, \JsonSerializable
{
    /** Raw value in bits per second. Always >= 0. */
    public readonly int|float $value;

    /**
     * Unit used by default when formatting this instance.
     *
     * {@see toString()} auto-scales within the same unit family (bit vs byte)
     * via {@see BitRateUnit::bestFit()}.
     */
    public readonly BitRateUnit $displayUnit;

    /** Maximum iterations allowed in {@see range()} to prevent infinite loops. */
    private const int MAX_RANGE_ITERATIONS = 1_000_000;

    private const float EPSILON = 1.0e-10;

    /**
     * @throws \InvalidArgumentException If the resolved value is negative.
     */
    private function __construct(int|float $value, BitRateUnit $displayUnit, int|float $factor = 1)
    {
        // All private factory factors are positive exact unit factors.
        // Raw values need finite validation here; scaled values receive
        // it from Number. Check the source sign before any multiplication.
        if ($value < 0 || ($factor === 1 && !is_finite($value))) {
            throw new \InvalidArgumentException(
                'BitRate value must be >= 0, ' . self::describeNumber($value) . ' given.'
            );
        }

        if ($factor !== 1) {
            try {
                if (is_float($value)) {
                    $value = FloatMath::multiply($value, $factor);
                } elseif (is_int($factor)) {
                    $value = IntegerMath::multiply($value, $factor, NativeResultMode::PreferInteger);
                } elseif ($value !== 0) {
                    // Preserve native integer zero even when a unit factor
                    // exceeds the native integer width.
                    $value = NativeMath::multiply($value, $factor, NativeResultMode::PreferInteger);
                }
            } catch (InvalidNumberException $error) {
                throw new \InvalidArgumentException(
                    'BitRate value must be >= 0, ' . self::describeNumber($value) . ' given.',
                    previous: $error,
                );
            } catch (NumberOverflowException $error) {
                throw new \InvalidArgumentException('Bit rate must be finite.', previous: $error);
            }
        }

        $this->value       = $value;
        $this->displayUnit = $displayUnit;
    }
    public static function bps(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        return new self($value, $displayUnit ?? BitRateUnit::BPS);
    }

    public static function kbps(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::KBPS;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }

    public static function mbps(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::MBPS;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }

    public static function gbps(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::GBPS;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }

    public static function tbps(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::TBPS;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }
    public static function bytesPerSecond(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::BPS_BYTE;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }

    public static function kilobytesPerSecond(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::KBPS_BYTE;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }

    public static function megabytesPerSecond(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::MBPS_BYTE;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }

    public static function gigabytesPerSecond(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::GBPS_BYTE;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }

    public static function terabytesPerSecond(int|float $value, ?BitRateUnit $displayUnit = null): self
    {
        $unit = BitRateUnit::TBPS_BYTE;
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }


    /**
     * Creates a BitRate from a numeric value and a {@see BitRateUnit}.
     * The source unit becomes the display unit unless overridden.
     */
    public static function from(int|float $value, BitRateUnit $unit, ?BitRateUnit $displayUnit = null): self
    {
        return new self($value, $displayUnit ?? $unit, $unit->bitsFactor());
    }


    /**
     * Creates a BitRate from a numeric value and a unit label string.
     *
     * @throws \ValueError If the label is not recognised.
     */
    public static function fromLabel(int|float $value, string $unit, ?BitRateUnit $displayUnit = null): self
    {
        $resolved = BitRateUnit::fromLabel($unit);
        return self::from($value, $resolved, $displayUnit);
    }

    /**
     * Creates a BitRate from a human-readable string such as "5 Mbps", "10 MBps",
     * ".5 Gbps", or "1e3 kbps". The parsed unit becomes the display unit unless
     * overridden.
     *
     * @throws \InvalidArgumentException On negative or unparseable value.
     * @throws \ValueError               On unrecognised unit label.
     */
    public static function fromHumanReadable(string $rateString, ?BitRateUnit $displayUnit = null): self
    {
        [$bps, $unit] = self::parseString($rateString);
        return new self($bps, $displayUnit ?? $unit);
    }

    /**
     * Creates a BitRate from a raw bits-per-second value.
     * Use when you already have bps and just need to wrap it.
     */
    public static function ofBps(int|float $bps, ?BitRateUnit $displayUnit = null): self
    {
        return new self($bps, $displayUnit ?? BitRateUnit::MBPS);
    }


    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * {@inheritdoc}
     *
     * @return array{bps: int|float, human: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'bps'   => $this->value,
            'human' => $this->toString(),
        ];
    }

    /**
     * Human-readable representation.
     *
     * Auto-scales within the display unit's family via {@see BitRateUnit::bestFit()}.
     * Pass $unit to force a specific unit.
     */
    public function toString(?BitRateUnit $unit = null, int $precision = 2, string $delim = ' '): string
    {
        $unit = $unit ?? BitRateUnit::bestFit($this->value, $this->displayUnit->isBit());
        return $this->to($unit, $precision, $delim);
    }

    /**
     * Converts to the given unit and returns a formatted string.
     *
     * @param int|null $precision Decimal places; null = no rounding.
     */
    public function to(BitRateUnit $unit, ?int $precision = null, string $delim = ' '): string
    {
        return $this->getRateValue($unit, $precision) . $delim . $unit->value;
    }

    public function toKbps(?int $precision = null, string $delim = ' '): string { return $this->to(BitRateUnit::KBPS, $precision, $delim); }
    public function toMbps(?int $precision = null, string $delim = ' '): string { return $this->to(BitRateUnit::MBPS, $precision, $delim); }
    public function toGbps(?int $precision = null, string $delim = ' '): string { return $this->to(BitRateUnit::GBPS, $precision, $delim); }
    public function toTbps(?int $precision = null, string $delim = ' '): string { return $this->to(BitRateUnit::TBPS, $precision, $delim); }
    public function toKilobytesPerSecond(?int $precision = null, string $delim = ' '): string { return $this->to(BitRateUnit::KBPS_BYTE, $precision, $delim); }
    public function toMegabytesPerSecond(?int $precision = null, string $delim = ' '): string { return $this->to(BitRateUnit::MBPS_BYTE, $precision, $delim); }
    public function toGigabytesPerSecond(?int $precision = null, string $delim = ' '): string { return $this->to(BitRateUnit::GBPS_BYTE, $precision, $delim); }
    public function toTerabytesPerSecond(?int $precision = null, string $delim = ' '): string { return $this->to(BitRateUnit::TBPS_BYTE, $precision, $delim); }

    /** Raw value in bits per second (same as {@see $value}). */
    public function toBits(): int|float { return $this->value; }

    /** Raw value in bytes per second. */
    public function toBytes(): int|float { return $this->getRateValue(BitRateUnit::BPS_BYTE); }

    /**
     * Returns the value rounded to the nearest integer bits per second.
     *
     * @param int $roundingMode One of PHP_ROUND_HALF_UP, PHP_ROUND_HALF_DOWN,
     *                          PHP_ROUND_HALF_EVEN, PHP_ROUND_HALF_ODD.
     */
    public function toInt(int $roundingMode = PHP_ROUND_HALF_UP): int
    {
        if (!in_array($roundingMode, [PHP_ROUND_HALF_UP, PHP_ROUND_HALF_DOWN, PHP_ROUND_HALF_EVEN, PHP_ROUND_HALF_ODD], true)) {
            throw new \ValueError('Unsupported rounding mode.');
        }

        if (is_int($this->value)) {
            return $this->value;
        }

        $mode = match ($roundingMode) {
            PHP_ROUND_HALF_UP => \RoundingMode::HalfAwayFromZero,
            PHP_ROUND_HALF_DOWN => \RoundingMode::HalfTowardsZero,
            PHP_ROUND_HALF_EVEN => \RoundingMode::HalfEven,
            PHP_ROUND_HALF_ODD => \RoundingMode::HalfOdd,
        };
        return NumberParser::parseInt(NativeMath::round($this->value, 0, $mode));
    }

    /** Raw numeric value in the given unit without formatting. */
    public function getRateValue(BitRateUnit $unit, ?int $precision = null): float|int
    {
        if ($this->value === 0) {
            return 0;
        }
        $factor = $unit->bitsFactor();
        $value = is_float($this->value)
            ? FloatMath::divide($this->value, $factor)
            : NativeMath::divide($this->value, $factor, NativeResultMode::PreferInteger);
        return $precision !== null ? NativeMath::round($value, $precision, mode: NativeResultMode::PreferInteger) : $value;
    }

    /** Returns a copy with a different display unit. */
    public function withDisplayUnit(BitRateUnit $displayUnit): self
    {
        return new self($this->value, $displayUnit);
    }


    public function compare(self|int|float|string $operand): int
    {
        return NumericComparator::compareNative($this->value, self::parse($operand));
    }

    public function equalTo(self|int|float|string $operand): bool
    {
        return $this->compare($operand) === 0;
    }

    /** Explicit approximate comparison; never used for ordering. */
    public function approximatelyEquals(self|int|float|string $operand, float $epsilon = self::EPSILON): bool
    {
        if (!is_finite($epsilon) || $epsilon < 0) {
            throw new \InvalidArgumentException('Comparison tolerance must be finite and nonnegative.');
        }

        $b = self::parse($operand);
        if ($epsilon === 0.0) {
            return NumericComparator::compareNative($this->value, $b) === 0;
        }

        return abs(NativeMath::subtract($this->value, $b, NativeResultMode::PreferInteger)) <= max($epsilon, $epsilon * max(abs($this->value), abs($b)));
    }

    public function lessThan(self|int|float|string $operand): bool
    {
        return $this->compare($operand) < 0;
    }

    public function greaterThan(self|int|float|string $operand): bool
    {
        return $this->compare($operand) > 0;
    }

    public function lessThanOrEqual(self|int|float|string $operand): bool
    {
        return $this->compare($operand) <= 0;
    }

    public function greaterThanOrEqual(self|int|float|string $operand): bool
    {
        return $this->compare($operand) >= 0;
    }
    /** @param array<self|int|float|string> $operands */
    public function equalToAny(array $operands): bool
    {
        foreach ($operands as $operand) {
            if ($this->equalTo($operand)) return true;
        }
        return false;
    }

    /** @param array<self|int|float|string> $operands */
    public function lessThanAll(array $operands): bool
    {
        foreach ($operands as $operand) {
            if (!$this->lessThan($operand)) return false;
        }
        return true;
    }

    /** @param array<self|int|float|string> $operands */
    public function lessThanAny(array $operands): bool
    {
        foreach ($operands as $operand) {
            if ($this->lessThan($operand)) return true;
        }
        return false;
    }

    /** @param array<self|int|float|string> $operands */
    public function greaterThanAll(array $operands): bool
    {
        foreach ($operands as $operand) {
            if (!$this->greaterThan($operand)) return false;
        }
        return true;
    }

    /** @param array<self|int|float|string> $operands */
    public function greaterThanAny(array $operands): bool
    {
        foreach ($operands as $operand) {
            if ($this->greaterThan($operand)) return true;
        }
        return false;
    }

    /** @param array<self|int|float|string> $operands */
    public function lessThanOrEqualAll(array $operands): bool
    {
        foreach ($operands as $operand) {
            if (!$this->lessThanOrEqual($operand)) return false;
        }
        return true;
    }

    /** @param array<self|int|float|string> $operands */
    public function lessThanOrEqualAny(array $operands): bool
    {
        foreach ($operands as $operand) {
            if ($this->lessThanOrEqual($operand)) return true;
        }
        return false;
    }

    /** @param array<self|int|float|string> $operands */
    public function greaterThanOrEqualAll(array $operands): bool
    {
        foreach ($operands as $operand) {
            if (!$this->greaterThanOrEqual($operand)) return false;
        }
        return true;
    }

    /** @param array<self|int|float|string> $operands */
    public function greaterThanOrEqualAny(array $operands): bool
    {
        foreach ($operands as $operand) {
            if ($this->greaterThanOrEqual($operand)) return true;
        }
        return false;
    }

    /** Checks if the value is between min and max (inclusive). */
    public function between(self|int|float|string $min, self|int|float|string $max): bool
    {
        return $this->greaterThanOrEqual($min) && $this->lessThanOrEqual($max);
    }

    /**
     * Checks if the value falls within any/all of the supplied [min, max] ranges.
     *
     * @param array<array{0: self|int|float|string, 1: self|int|float|string}> $ranges
     * @throws \InvalidArgumentException On malformed range entry.
     */
    public function inRanges(array $ranges, string $mode = Byte::MODE_ANY): bool
    {
        $results = [];

        foreach ($ranges as $range) {
            if (!is_array($range) || !array_is_list($range) || count($range) !== 2) {
                throw new \InvalidArgumentException(
                    'Each range must be a two-element array [min, max].'
                );
            }

            $results[] = $this->between($range[0], $range[1]);
        }

        return match ($mode) {
            Byte::MODE_ALL => !in_array(false, $results, true),
            Byte::MODE_ANY => in_array(true, $results, true),
            default => throw new \InvalidArgumentException("Invalid mode: $mode"),
        };
    }


    public function increment(self|int|float|string $value): self
    {
        return new self(NativeMath::add($this->value, self::parse($value), NativeResultMode::PreferInteger), $this->displayUnit);
    }

    /**
     * @throws \InvalidArgumentException If the result would become negative.
     */
    public function decrement(self|int|float|string $value): self
    {
        $operand = self::parse($value);

        if (NumericComparator::compareNative($operand, $this->value) > 0) {
            throw new \InvalidArgumentException(
                "Cannot decrement: operand ($operand bps) exceeds current value ({$this->value} bps)."
            );
        }

        return new self(NativeMath::subtract($this->value, $operand, NativeResultMode::PreferInteger), $this->displayUnit);
    }

    /**
     * @throws \InvalidArgumentException If the factor is negative.
     */
    public function multiply(int|float $factor): self
    {
        if (!is_finite($factor) || $factor < 0) {
            throw new \InvalidArgumentException(
                'Multiply factor must be >= 0, ' . self::describeNumber($factor) . ' given.'
            );
        }

        return new self(NativeMath::multiply($this->value, $factor, NativeResultMode::PreferInteger), $this->displayUnit);
    }

    /**
     * Divides the rate by a scalar factor.
     *
     * Accepts scalars only (not BitRate operands) because division of one rate
     * by another yields a dimensionless ratio, not a rate. Use that directly
     * if you need the ratio: $a->value / $b->value.
     *
     * @throws \DivisionByZeroError      If the divisor is zero.
     * @throws \InvalidArgumentException If the divisor is negative.
     */
    public function divide(int|float $divisor): self
    {
        if ($divisor == 0) {
            throw new \DivisionByZeroError('Cannot divide by zero.');
        }

        if (!is_finite($divisor) || $divisor < 0) {
            throw new \InvalidArgumentException(
                'Divisor must be > 0, ' . self::describeNumber($divisor) . ' given.'
            );
        }

        return new self(NativeMath::divide($this->value, $divisor, NativeResultMode::PreferInteger), $this->displayUnit);
    }

    /**
     * Returns a throttled copy at the given factor (0.0-1.0).
     *
     * @throws \InvalidArgumentException If factor is outside [0, 1].
     */
    public function throttle(float $factor): self
    {
        if (!is_finite($factor) || $factor < 0.0 || $factor > 1.0) {
            throw new \InvalidArgumentException(
                'Throttle factor must be between 0 and 1, ' . self::describeNumber($factor) . ' given.'
            );
        }

        return $this->multiply($factor);
    }

    /**
     * Returns a new instance with the largest value among this and the given operands.
     *
     * Usage: $rate->max(5000, 10000, '100 Mbps')
     */
    public function max(self|int|float|string ...$values): self
    {
        $max = $this->value;

        foreach ($values as $v) {
            $max = NumericAggregate::max([$max, self::parse($v)]);
        }

        return new self($max, $this->displayUnit);
    }

    /**
     * Returns a new instance with the smallest value among this and the given operands.
     *
     * Usage: $rate->min(5000, 10000, '100 Mbps')
     */
    public function min(self|int|float|string ...$values): self
    {
        $min = $this->value;

        foreach ($values as $v) {
            $min = NumericAggregate::min([$min, self::parse($v)]);
        }

        return new self($min, $this->displayUnit);
    }


    /**
     * Calculates transfer time in seconds for the given data size.
     *
     * @throws \InvalidArgumentException If the rate is zero.
     */
    public function calculateTransferTime(Byte|int|float|string $dataSize): float
    {
        if ($this->value == 0) {
            throw new \InvalidArgumentException(
                'Cannot calculate transfer time: BitRate is zero.'
            );
        }

        $bytes = $dataSize instanceof Byte ? $dataSize->value : Byte::parse($dataSize);

        if ($bytes < 0) {
            throw new \InvalidArgumentException('Data size must be nonnegative.');
        }
        return (new Byte($bytes))->getTransferTime($this);
    }

    /**
     * Returns how much data can be transferred in the given number of seconds.
     */
    public function calculateTransferAmount(int|float $seconds): Byte
    {
        if (!is_finite($seconds) || $seconds < 0) {
            throw new \InvalidArgumentException('Transfer duration must be finite and nonnegative.');
        }
        try {
            return Byte::b(NativeMath::multiplyDivide($this->value, $seconds, 8, NativeResultMode::PreferInteger));
        } catch (NumberOverflowException $error) {
            throw new \InvalidArgumentException('Transfer amount must be finite.', previous: $error);
        }
    }

    /** Alias of {@see calculateTransferAmount()}. */
    public function estimateFileSize(int|float $seconds): Byte
    {
        return $this->calculateTransferAmount($seconds);
    }


    /**
     * @param array<self|int|float|string> $rates
     * @throws \InvalidArgumentException If the array is empty.
     */
    public static function sum(array $rates, BitRateUnit $displayUnit = BitRateUnit::MBPS): self
    {
        if (empty($rates)) {
            throw new \InvalidArgumentException('Cannot compute sum of an empty array.');
        }

        $values = array_map(static fn (mixed $rate): int|float => self::parse($rate), $rates);
        try {
            return new self(NumericAggregate::sum($values, NativeResultMode::PreferInteger), $displayUnit);
        } catch (NumberOverflowException $error) {
            throw new \InvalidArgumentException('Bit rate must be finite.', previous: $error);
        }
    }

    /**
     * @throws \InvalidArgumentException If the array is empty.
     */
    public static function average(array $rates, BitRateUnit $displayUnit = BitRateUnit::MBPS): self
    {
        if (empty($rates)) {
            throw new \InvalidArgumentException('Cannot compute average of an empty array.');
        }

        return new self(NumericAggregate::average(array_map(static fn (mixed $rate): int|float => self::parse($rate), $rates), NativeResultMode::PreferInteger), $displayUnit);
    }

    /**
     * @throws \InvalidArgumentException If the array is empty.
     */
    public static function maximum(array $rates, BitRateUnit $displayUnit = BitRateUnit::MBPS): self
    {
        if (empty($rates)) {
            throw new \InvalidArgumentException('Cannot find maximum of an empty array.');
        }

        $values = array_map(static fn(mixed $rate): int|float => self::parse($rate), $rates);
        return new self(NumericAggregate::max($values), $displayUnit);
    }

    /**
     * @throws \InvalidArgumentException If the array is empty.
     */
    public static function minimum(array $rates, BitRateUnit $displayUnit = BitRateUnit::MBPS): self
    {
        if (empty($rates)) {
            throw new \InvalidArgumentException('Cannot find minimum of an empty array.');
        }

        $values = array_map(static fn(mixed $rate): int|float => self::parse($rate), $rates);
        return new self(NumericAggregate::min($values), $displayUnit);
    }

    /**
     * Creates an array of BitRate instances within a specified range.
     *
     * Each term is rounded once from the exact represented progression.
     * The shared Number sequence preflights and enforces the allocation cap.
     *
     * @return self[]
     * @throws \InvalidArgumentException If end < start, step <= 0, or
     *                                   iteration count exceeds {@see MAX_RANGE_ITERATIONS}.
     */
    public static function range(
        self|int|float|string $start,
        self|int|float|string $end,
        self|int|float|string $step        = 1000,
        BitRateUnit           $displayUnit = BitRateUnit::MBPS,
    ): array {
        $startValue = self::parse($start);
        $endValue   = self::parse($end);
        $stepValue  = self::parse($step);

        $result = [];
        try {
            foreach (NumericSequence::boundedAscending($startValue, $endValue, $stepValue, self::MAX_RANGE_ITERATIONS) as $value) {
                $result[] = new self($value, $displayUnit);
            }
        } catch (NumberExceptionInterface $error) {
            throw new \InvalidArgumentException($error->getMessage(), previous: $error);
        }
        return $result;
    }


    /**
     * Parses a human-readable rate string into [bitsPerSecond, BitRateUnit].
     *
     * Accepts unsigned decimal or scientific values:
     * optional leading dot (.5), scientific notation (1e3), unit labels of
     * any length. Examples: "10 Mbps", ".5 Gbps", "1e3 kbps", "100MBps".
     *
     * @return array{0: int|float, 1: BitRateUnit}
     *
     * @throws \InvalidArgumentException On unrecognised format or negative value.
     * @throws \ValueError               On unrecognised unit label.
     */
    private static function parseString(string $value): array
    {
        $value = trim($value);

        if (!preg_match('/\A(\d*\.?\d+(?:[eE][+-]?\d+)?)\s*([a-zA-Z][a-zA-Z _\/-]*)\z/', $value, $matches)) {
            throw new \InvalidArgumentException(
                "Failed to parse rate '$value': expected a number followed by a unit (e.g. \"10 Mbps\", \".5 Gbps\", \"1e3 kbps\")."
            );
        }

        $unit = BitRateUnit::fromLabel($matches[2]);

        try {
            // Every rate unit factor is an exact integer below 2^53,
            // including the float representation on 32-bit PHP.
            $factor = $unit->bitsFactor();
            $decimalFactor = is_int($factor) ? (string) $factor : sprintf('%.0F', $factor);
            $result = NumberParser::scaleDecimal($matches[1], $decimalFactor, allowUnderflow: true);
        } catch (NumberOverflowException $error) {
            throw new \InvalidArgumentException('Bit rate must be finite.', previous: $error);
        }
        return [$result, $unit];
    }

    /** Extracts the bps value from any operand type. */
    private static function describeNumber(int|float $value): string
    {
        return is_nan($value) ? 'NAN' : (string) $value;
    }

    /**
     * Resolve a nonnegative finite rate to bits per second. Numeric values
     * and unitless numeric strings are in bps; labeled strings use their
     * exact decimal unit factor. This is also the shared operand parser.
     *
     * @throws \InvalidArgumentException For an invalid rate.
     * @throws \ValueError For an unsupported unit.
     */
    public static function parse(self|int|float|string $operand): int|float
    {
        if ($operand instanceof self) {
            return $operand->value;
        }

        if (is_numeric($operand)) {
            try {
                $result = is_string($operand)
                    ? NumberParser::scaleDecimal($operand, '1', allowUnderflow: true) + 0
                    : $operand + 0;
            } catch (NumberOverflowException $error) {
                throw new \InvalidArgumentException('Bit rate must be finite.', previous: $error);
            }

            if (!is_finite($result) || $result < 0) {
                throw new \InvalidArgumentException(
                    'BitRate value must be >= 0, ' . self::describeNumber($result) . ' given.'
                );
            }

            return $result;
        }

        return self::parseString((string) $operand)[0];
    }
}
