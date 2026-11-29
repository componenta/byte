<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Internal;

use Componenta\Stdlib\ByteUnit;
use InvalidArgumentException;

/** @internal Exact conversion of nonnegative decimal sizes to native whole bytes. */
final class WholeByteParser
{
    public static function parse(int|string $size): int
    {
        if (is_int($size)) {
            if ($size < 0) {
                throw new InvalidArgumentException('Byte count cannot be negative.');
            }
            return $size;
        }

        // Configured size literals are deliberately bounded. Do not allocate
        // a huge coefficient or expand an attacker-controlled exponent.
        if (strlen($size) > 512 || str_contains($size, "\0")) {
            throw new InvalidArgumentException('Invalid whole-byte size.');
        }
        $literal = trim($size, " \t\r\n\v\f");
        if (preg_match('/\A(?<sign>[+-]?)(?<whole>[0-9]*)(?:\.(?<fraction>[0-9]*))?(?:[eE](?<exponent>[+-]?[0-9]+))?(?:[ \t]*(?<unit>[A-Za-z]{1,3}))?\z/', $literal, $parts, PREG_UNMATCHED_AS_NULL) !== 1
            || ($parts['whole'] === '' && ($parts['fraction'] ?? '') === '')) {
            throw new InvalidArgumentException('Invalid whole-byte size.');
        }

        try {
            $unit = ByteUnit::fromLabel($parts['unit'] ?? 'B');
        } catch (\ValueError) {
            throw new InvalidArgumentException('Unsupported byte unit.');
        }

        $fraction = $parts['fraction'] ?? '';
        $digits = ltrim($parts['whole'] . $fraction, '0');
        if ($digits === '') {
            return 0;
        }
        if ($parts['sign'] === '-') {
            throw new InvalidArgumentException('Byte count cannot be negative.');
        }

        $exponent = $parts['exponent'] ?? '0';
        if (strlen(ltrim($exponent, '+-0')) > 4) {
            throw new InvalidArgumentException('Byte count is not a representable whole integer.');
        }
        $scale = (int) $exponent - strlen($fraction);

        if ($unit->isBinary()) {
            // Multiply a decimal coefficient by 1024 at most eight times.
            // Every intermediate carry is bounded by 1023.
            for ($i = 0; $i < $unit->exponent(); ++$i) {
                $digits = self::multiply1024($digits);
            }
        } else {
            // SI multipliers are powers of ten; no arithmetic is necessary.
            $scale += 3 * $unit->exponent();
        }

        if ($scale < 0) {
            $discard = -$scale;
            if ($discard >= strlen($digits)
                || strspn($digits, '0', strlen($digits) - $discard, $discard) !== $discard) {
                throw new InvalidArgumentException('Byte count must be a whole number.');
            }
            $digits = substr($digits, 0, -$discard);
        } elseif ($scale > 0) {
            if (strlen($digits) + $scale > strlen((string) PHP_INT_MAX)) {
                throw new InvalidArgumentException('Byte count exceeds the native integer range.');
            }
            $digits .= str_repeat('0', $scale);
        }

        $limit = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($limit)
            || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new InvalidArgumentException('Byte count exceeds the native integer range.');
        }
        return (int) $digits;
    }

    private static function multiply1024(string $digits): string
    {
        $reversed = '';
        $carry = 0;
        for ($i = strlen($digits) - 1; $i >= 0; --$i) {
            $product = ((int) $digits[$i]) * 1024 + $carry;
            $reversed .= (string) ($product % 10);
            $carry = intdiv($product, 10);
        }
        return ($carry === 0 ? '' : (string) $carry) . strrev($reversed);
    }
}
