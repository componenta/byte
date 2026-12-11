<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Internal;

use Componenta\Number\NumberParser;
use Componenta\Number\Exception\NumberExceptionInterface;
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
        if (preg_match('/\A(?<number>[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?)(?:[ \t]*(?<unit>[A-Za-z]{1,3}))?\z/', $literal, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            throw new InvalidArgumentException('Invalid whole-byte size.');
        }

        try {
            $unit = ByteUnit::fromLabel($parts['unit'] ?? 'B');
        } catch (\ValueError) {
            throw new InvalidArgumentException('Unsupported byte unit.');
        }

        try {
            $bytes = NumberParser::scaleDecimalToInt($parts['number'], $unit->decimalMultiplier());
        } catch (NumberExceptionInterface $error) {
            throw new InvalidArgumentException('Byte count must be a representable whole integer.', previous: $error);
        }
        if ($bytes < 0) {
            throw new InvalidArgumentException('Byte count cannot be negative.');
        }
        return $bytes;
    }
}
