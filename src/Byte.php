<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Componenta\Number\Exception\NumberOverflowException;
use Componenta\Number\Exception\NumberExceptionInterface;
use Componenta\Number\FloatMath;
use Componenta\Number\IntegerMath;
use Componenta\Number\NativeMath;
use Componenta\Number\NativeResultMode;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericAggregate;
use Componenta\Number\NumericComparator;
use Componenta\Number\NumericSequence;
use Componenta\Stdlib\Internal\ByteFactors;
use Componenta\Stdlib\Internal\QuantityOperands;

/**
 * Class Byte
 *
 * Represents a quantity of bytes and provides methods for converting between different units
 * (e.g., B, kB, MB, GB, TB, etc.). It offers utility functions for arithmetic operations, comparisons,
 * and human-readable formatting. The class implements the {@see \Stringable} interface, so it can be directly
 * cast to a string using a humanized format.
 */
final class Byte implements \Stringable
{
    public const int COMPARE_LT = -1;
    public const int COMPARE_EQ = 0;
    public const int COMPARE_GT = 1;

    public const string MODE_ALL = 'all';
    public const string MODE_ANY = 'any';

    private const int MAX_RANGE_ITERATIONS = 1_000_000;

    /**
     * The value in bytes, stored as an integer or float.
     */
    public readonly int|float $value;


    public function __construct(int|float|string $value)
    {
        // Native inputs need no string or object dispatch. Keep the same
        // finite-value check and signed-zero normalization as parse().
        $this->value = is_int($value)
            ? $value
            : (is_float($value) ? self::finite($value + 0.0) : self::parse($value));
    }


    public static function new(int|float|string $value): self
    {
        return new self($value);
    }

    public static function b(int|float $value): self
    {
        return new self($value);
    }

    public static function kb(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::KB, false));
    }

    public static function mb(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::MB, false));
    }

    public static function gb(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::GB, false));
    }

    public static function tb(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::TB, false));
    }

    public static function pb(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::PB, false));
    }

    public static function eb(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::EB, false));
    }

    public static function zb(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::ZB, false));
    }

    public static function yb(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::YB, false));
    }

    /**
     * Creates a Byte instance from a value in any supported unit.
     *
     * @throws \InvalidArgumentException If the unit is not supported.
     */
    public static function from(int|float $value, string|ByteUnit $unit): self
    {
        return new self(self::convertUnit($value, self::resolveUnit($unit), false));
    }

    /**
     * Creates a Byte instance from a bit value.
     */
    public static function kib(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::KIB, false));
    }

    public static function mib(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::MIB, false));
    }

    public static function gib(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::GIB, false));
    }

    public static function tib(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::TIB, false));
    }

    public static function pib(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::PIB, false));
    }

    public static function eib(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::EIB, false));
    }

    public static function zib(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::ZIB, false));
    }

    public static function yib(int|float $value): self
    {
        return new self(self::convertUnit($value, ByteUnit::YIB, false));
    }

    public static function fromBits(int|float $bits): self
    {
        return new self(NativeMath::divide($bits, 8, is_int($bits) ? NativeResultMode::PreferInteger : NativeResultMode::Checked));
    }

    /**
     * Creates a Byte object from a human-readable size string (e.g. "5 MB", "1.5GB").
     *
     * @throws \InvalidArgumentException If the string format is invalid.
     */
    public static function fromHumanReadable(string $sizeString): self
    {
        return new self($sizeString);
    }


    public function __toString(): string
    {
        return self::humanize($this->value);
    }

    /** Alias of __toString(). */
    public function toString(): string
    {
        return self::humanize($this->value);
    }

    /**
     * Converts the byte value to the specified unit and returns a formatted string.
     *
     * @param string   $unit      Target unit, case-insensitive (e.g. 'MB', 'gb').
     * @param int|null $precision Decimal places to round to; null means no rounding.
     * @param string   $delim     Delimiter between number and unit label.
     *
     * @throws \InvalidArgumentException If the unit is not supported.
     */
    public function to(string|ByteUnit $unit = 'B', ?int $precision = null, string $delim = ' '): string
    {
        $resolved = self::resolveUnit($unit);
        return $this->getValue($resolved, $precision) . $delim . $resolved->label();
    }

    public function toKb(?int $precision = null, string $delim = ' '): string
    {
        return $this->to('kB', $precision, $delim);
    }

    public function toMb(?int $precision = null, string $delim = ' '): string
    {
        return $this->to('MB', $precision, $delim);
    }

    public function toGb(?int $precision = null, string $delim = ' '): string
    {
        return $this->to('GB', $precision, $delim);
    }

    public function toTb(?int $precision = null, string $delim = ' '): string
    {
        return $this->to('TB', $precision, $delim);
    }

    public function toPb(?int $precision = null, string $delim = ' '): string
    {
        return $this->to('PB', $precision, $delim);
    }

    public function toEb(?int $precision = null, string $delim = ' '): string
    {
        return $this->to('EB', $precision, $delim);
    }

    public function toZb(?int $precision = null, string $delim = ' '): string
    {
        return $this->to('ZB', $precision, $delim);
    }

    public function toYb(?int $precision = null, string $delim = ' '): string
    {
        return $this->to('YB', $precision, $delim);
    }

    /**
     * Returns the raw numeric value in a specific unit without formatting.
     *
     * @throws \InvalidArgumentException If the unit is not supported.
     */
    public function getValue(string|ByteUnit $unit, ?int $precision = null): float|int
    {
        $value = self::convertUnit($this->value, self::resolveUnit($unit), true);

        return $precision !== null ? NativeMath::round($value, $precision, mode: NativeResultMode::PreferInteger) : $value;
    }

    /** Converts bytes to bits. */
    public function toBits(): int|float
    {
        try {
            return NativeMath::multiply($this->value, 8, is_int($this->value) ? NativeResultMode::PreferInteger : NativeResultMode::Checked);
        } catch (NumberOverflowException $error) {
            throw new \InvalidArgumentException('Byte size must be finite.', previous: $error);
        }
    }

    /**
     * Converts the given byte value to a human-readable string with appropriate units.
     */
    public static function humanize(int|float $bytes, int $precision = 2, string $delim = ' '): string
    {
        $unit = ByteUnit::bestFit(abs($bytes));
        $value = self::convertUnit($bytes, $unit, true);
        $value = NativeMath::round($value, $precision, mode: NativeResultMode::PreferInteger);

        return $value . $delim . $unit->label();
    }


    /** Three-way comparison with one operand. */
    public function compare(Byte|int|float|string $operand): int
    {
        return NumericComparator::compareNative($this->value, self::parse($operand));
    }

    public function equalTo(Byte|int|float|string|array $operand, string $mode = self::MODE_ALL): bool
    {
        return $this->applyComparisonMode(
            $operand,
            fn($item) => $this->compare($item) === 0,
            $mode,
        );
    }

    public function lessThan(Byte|int|float|string|array $operand, string $mode = self::MODE_ALL): bool
    {
        return $this->applyComparisonMode(
            $operand,
            fn($item) => $this->compare($item) < 0,
            $mode,
        );
    }

    public function greaterThan(Byte|int|float|string|array $operand, string $mode = self::MODE_ALL): bool
    {
        return $this->applyComparisonMode(
            $operand,
            fn($item) => $this->compare($item) > 0,
            $mode,
        );
    }

    public function lessThanOrEqual(Byte|int|float|string|array $operand, string $mode = self::MODE_ALL): bool
    {
        return $this->applyComparisonMode(
            $operand,
            fn($item) => $this->compare($item) <= 0,
            $mode,
        );
    }

    public function greaterThanOrEqual(Byte|int|float|string|array $operand, string $mode = self::MODE_ALL): bool
    {
        return $this->applyComparisonMode(
            $operand,
            fn($item) => $this->compare($item) >= 0,
            $mode,
        );
    }

    /**
     * Checks if the current value is between min and max (inclusive).
     */
    public function between(Byte|int|float|string $min, Byte|int|float|string $max): bool
    {
        return $this->compare($min) >= 0 && $this->compare($max) <= 0;
    }

    /**
     * Checks if the current value falls within any/all of the supplied [min, max] ranges.
     *
     * @param array<array{0: Byte|int|float|string, 1: Byte|int|float|string}> $ranges
     *
     * @throws \InvalidArgumentException On malformed range or invalid mode.
     */
    public function inRanges(array $ranges, string $mode = self::MODE_ANY): bool
    {
        $results = [];

        foreach ($ranges as $range) {
            if (!is_array($range) || !array_is_list($range) || count($range) !== 2) {
                throw new \InvalidArgumentException(
                    'Each range must be an array with exactly two elements [min, max].'
                );
            }

            $results[] = $this->between($range[0], $range[1]);
        }

        return match ($mode) {
            self::MODE_ALL => !in_array(false, $results, true),
            self::MODE_ANY => in_array(true, $results, true),
            default        => throw new \InvalidArgumentException("Invalid mode: $mode"),
        };
    }


    public function increment(Byte|int|float|string $value): self
    {
        return new self(NativeMath::add($this->value, self::parse($value), NativeResultMode::PreferInteger));
    }

    /**
     * @throws \LogicException If the operand exceeds the current value.
     */
    public function decrement(Byte|int|float|string $value): self
    {
        $parsed = self::parse($value);

        if (NumericComparator::compareNative($parsed, $this->value) > 0) {
            throw new \LogicException(
                "Cannot decrement: operand ($parsed) exceeds current value ({$this->value})."
            );
        }

        return new self(NativeMath::subtract($this->value, $parsed, NativeResultMode::PreferInteger));
    }

    /**
     * @throws \DivisionByZeroError If the divisor is zero.
     */
    public function divide(int|float $value): self
    {
        return new self(NativeMath::divide($this->value, self::nonZero($value), NativeResultMode::PreferInteger));
    }

    /** Dividing two sizes produces a dimensionless ratio. */
    public function ratio(Byte|int|float|string $value): int|float
    {
        return self::finite(NativeMath::divide($this->value, self::nonZero(self::parse($value)), NativeResultMode::PreferInteger));
    }

    private static function nonZero(int|float $value): int|float
    {
        if (self::finite($value) == 0) {
            throw new \DivisionByZeroError('Cannot divide by zero.');
        }

        return $value;
    }

    public function multiply(int|float $value): self
    {
        return new self(NativeMath::multiply($this->value, $value, NativeResultMode::PreferInteger));
    }

    /**
     * Returns the remainder of dividing the current value by the operand.
     * Uses the shared truncated-quotient remainder (not Euclidean modulo).
     *
     * @throws \DivisionByZeroError If the divisor is zero.
     */
    public function modulo(Byte|int|float|string $value): self
    {
        $parsed = self::parse($value);

        if ($parsed == 0) {
            throw new \DivisionByZeroError('Cannot take modulo with zero.');
        }

        return new self(NativeMath::remainder($this->value, $parsed, NativeResultMode::PreferInteger));
    }

    public function abs(): self
    {
        return new self(abs($this->value));
    }

    /** Returns a new instance with the larger of this value and the given operand(s). */
    public function max(Byte|int|float|string|array $values): self
    {
        $numbers = QuantityOperands::numbers(is_array($values) ? $values : [$values], self::parse(...), $this->value);
        return new self(NumericAggregate::max($numbers));
    }

    /** Returns a new instance with the smaller of this value and the given operand(s). */
    public function min(Byte|int|float|string|array $values): self
    {
        $numbers = QuantityOperands::numbers(is_array($values) ? $values : [$values], self::parse(...), $this->value);
        return new self(NumericAggregate::min($numbers));
    }


    public function isZero(): bool
    {
        return $this->value == 0;
    }

    public function isPositive(): bool
    {
        return $this->value > 0;
    }

    public function isNegative(): bool
    {
        return $this->value < 0;
    }


    /**
     * @param array<Byte|int|float|string> $bytes
     */
    public static function sum(array $bytes): self
    {
        $values = QuantityOperands::numbers($bytes, self::parse(...));
        try {
            return new self(NumericAggregate::sum($values, NativeResultMode::PreferInteger));
        } catch (NumberOverflowException $error) {
            throw new \InvalidArgumentException('Byte size must be finite.', previous: $error);
        }
    }

    /**
     * @param array<Byte|int|float|string> $bytes
     *
     * @throws \InvalidArgumentException If the array is empty.
     */
    public static function average(array $bytes): self
    {
        if (empty($bytes)) {
            throw new \InvalidArgumentException('Cannot compute average of an empty array.');
        }

        return new self(NumericAggregate::average(QuantityOperands::numbers($bytes, self::parse(...)), NativeResultMode::PreferInteger));
    }

    /**
     * @param array<Byte|int|float|string> $bytes
     *
     * @throws \InvalidArgumentException If the array is empty.
     */
    public static function maximum(array $bytes): self
    {
        if (empty($bytes)) {
            throw new \InvalidArgumentException('Cannot find maximum of an empty array.');
        }

        $values = QuantityOperands::numbers($bytes, self::parse(...));
        return new self(NumericAggregate::max($values));
    }

    /**
     * @param array<Byte|int|float|string> $bytes
     *
     * @throws \InvalidArgumentException If the array is empty.
     */
    public static function minimum(array $bytes): self
    {
        if (empty($bytes)) {
            throw new \InvalidArgumentException('Cannot find minimum of an empty array.');
        }

        $values = QuantityOperands::numbers($bytes, self::parse(...));
        return new self(NumericAggregate::min($values));
    }

    /**
     * Creates an array of Byte instances within a specified range.
     *
     * @throws \InvalidArgumentException If end < start or step <= 0.
     *
     * @return self[]
     */
    public static function range(
        Byte|int|float|string $start,
        Byte|int|float|string $end,
        Byte|int|float|string $step = 1,
    ): array {
        $startValue = self::parse($start);
        $endValue   = self::parse($end);
        $stepValue  = self::parse($step);

        $result = [];
        try {
            foreach (NumericSequence::boundedAscending($startValue, $endValue, $stepValue, self::MAX_RANGE_ITERATIONS) as $value) {
                $result[] = new self($value);
            }
        } catch (NumberExceptionInterface $error) {
            throw new \InvalidArgumentException($error->getMessage(), previous: $error);
        }
        return $result;
    }


    /**
     * Calculates the transfer time in seconds based on a bit rate.
     *
     * @throws \InvalidArgumentException If bit rate is zero or negative.
     */
    public function getTransferTime(BitRate|int|float|string $bitRate): float
    {
        $bitsPerSecond = BitRate::parse($bitRate);

        if ($this->value < 0 || $bitsPerSecond <= 0) {
            throw new \InvalidArgumentException('Bit rate must be greater than zero.');
        }

        try {
            return (float) NativeMath::multiplyDivide($this->value, 8, $bitsPerSecond);
        } catch (NumberOverflowException $error) {
            throw new \InvalidArgumentException('Transfer time must be finite.', previous: $error);
        }
    }

    /**
     * Formats the transfer time into a human-readable string based on a bit rate.
     */
    public function getFormattedTransferTime(BitRate|int|float|string $bitRate): string
    {
        return self::formatSeconds($this->getTransferTime($bitRate));
    }


    /**
     * Parse a nonnegative, exact native integer number of bytes.
     *
     * Decimal and exponent literals may carry an SI/IEC byte unit. Fractional
     * units are accepted only when the exact product is a whole byte.
     * String input is limited to 512 bytes; floats are intentionally excluded.
     *
     * @throws \InvalidArgumentException
     */
    public static function parseWholeBytes(int|string $size): int
    {
        return Internal\WholeByteParser::parse($size);
    }

    /**
     * Parses a Byte instance, a numeric value, or a human-readable string into a raw byte count.
     *
     * Accepted string formats: "1024", "5 MB", "1.5GB", "256kB".
     *
     * @throws \InvalidArgumentException On unrecognised format or unit.
     */
    public static function parse(self|int|float|string $value): int|float
    {
        if ($value instanceof self) {
            return $value->value;
        }

        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return self::finite($value + 0.0);
        }

        if (is_numeric($value)) {
            $number = $value;
            $factor = '1';
        } else {
            if (!preg_match('/\A([+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?)\s*([A-Za-z]{1,3})\z/', trim($value), $matches)) {
                throw new \InvalidArgumentException('Expected a number followed by a byte unit.');
            }
            $number = $matches[1];
            // The captured label contains only ASCII letters. Both canonical
            // labels and aliases have an exact coefficient in the shared table.
            $factor = (string) (ByteFactors::BY_LABEL[$matches[2]] ?? self::resolveUnit($matches[2])->decimalMultiplier());
        }

        try {
            // Byte normalizes negative zero on construction, as before.
            return NumberParser::scaleDecimal($number, $factor, allowUnderflow: true) + 0;
        } catch (NumberOverflowException $error) {
            throw new \InvalidArgumentException('Byte size must be finite.', previous: $error);
        }
    }

    private static function finite(int|float $value): int|float
    {
        if (!is_finite($value)) {
            throw new \InvalidArgumentException('Byte size must be finite.');
        }

        return $value;
    }

    private static function convertUnit(int|float $value, ByteUnit $unit, bool $divide): int|float
    {
        // Scaling by a positive integral unit cannot change integer zero.
        if ($value === 0) {
            return 0;
        }
        if ($unit === ByteUnit::B) {
            return self::finite($value);
        }
        try {
            // YB alone requires the exact decimal power path.
            if ($unit === ByteUnit::YB) {
                return NativeMath::scaleByPowerOfTen(
                    $value,
                    $divide ? -24 : 24,
                    is_int($value) ? NativeResultMode::PreferInteger : null,
                );
            }
            $factor = $unit->multiplier();
            if (is_float($value)) {
                // Both operands have exact binary64 representations here.
                return $divide
                    ? FloatMath::divide($value, $factor)
                    : FloatMath::multiply($value, $factor);
            }
            if ($divide) {
                return NativeMath::divide($value, $factor, NativeResultMode::PreferInteger);
            }
            return is_int($factor)
                ? IntegerMath::multiply($value, $factor, NativeResultMode::PreferInteger)
                : NativeMath::multiply($value, $factor, NativeResultMode::PreferInteger);
        } catch (NumberOverflowException $error) {
            throw new \InvalidArgumentException('Byte size must be finite.', previous: $error);
        }
    }

    private static function resolveUnit(string|ByteUnit $unit): ByteUnit
    {
        try {
            return $unit instanceof ByteUnit ? $unit : ByteUnit::fromLabel($unit);
        } catch (\ValueError $error) {
            throw new \InvalidArgumentException('Unsupported byte unit.', previous: $error);
        }
    }

    /**
     * Applies a boolean predicate against one value or an array, respecting MODE_ALL / MODE_ANY.
     *
     * @param callable(Byte|int|float|string): bool $predicate
     *
     * @throws \InvalidArgumentException On invalid mode.
     */
    private function applyComparisonMode(
        Byte|int|float|string|array $operand,
        callable $predicate,
        string $mode,
    ): bool {
        if ($mode !== self::MODE_ALL && $mode !== self::MODE_ANY) {
            throw new \InvalidArgumentException("Invalid mode: $mode");
        }

        if (!is_array($operand)) {
            return $predicate($operand);
        }

        $results = array_map($predicate, $operand);

        return match ($mode) {
            self::MODE_ALL => !in_array(false, $results, true),
            self::MODE_ANY => in_array(true, $results, true),
            default        => throw new \InvalidArgumentException("Invalid mode: $mode"),
        };
    }

    private static function formatSeconds(float $seconds): string
    {
        if ($seconds < 1) {
            return round($seconds, 3) . ' seconds';
        }

        $seconds = round($seconds);
        if ($seconds >= (float) PHP_INT_MAX + 1.0) {
            throw new \OverflowException('Transfer time exceeds integer range.');
        }
        $seconds = (int) $seconds;
        $days = intdiv($seconds, 86_400);
        $seconds %= 86_400;
        $hours = intdiv($seconds, 3_600);
        $seconds %= 3_600;
        $minutes = intdiv($seconds, 60);
        $seconds %= 60;

        $parts = [];

        foreach (['day' => $days, 'hour' => $hours, 'minute' => $minutes, 'second' => $seconds] as $label => $value) {
            if ($value === 0) {
                continue;
            }

            $parts[] = $value . ' ' . $label . ($value === 1 ? '' : 's');
        }

        return implode(', ', $parts);
    }
}
