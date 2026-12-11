<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

enum ByteUnit: string implements ByteUnitInterface
{
    case B = 'B';
    case KB = 'kB';
    case MB = 'MB';
    case GB = 'GB';
    case TB = 'TB';
    case PB = 'PB';
    case EB = 'EB';
    case ZB = 'ZB';
    case YB = 'YB';
    case KIB = 'KiB';
    case MIB = 'MiB';
    case GIB = 'GiB';
    case TIB = 'TiB';
    case PIB = 'PiB';
    case EIB = 'EiB';
    case ZIB = 'ZiB';
    case YIB = 'YiB';

    public function label(): string
    {
        return $this->value;
    }

    public function exponent(): int
    {
        return match ($this) {
            self::B => 0,
            self::KB, self::KIB => 1,
            self::MB, self::MIB => 2,
            self::GB, self::GIB => 3,
            self::TB, self::TIB => 4,
            self::PB, self::PIB => 5,
            self::EB, self::EIB => 6,
            self::ZB, self::ZIB => 7,
            self::YB, self::YIB => 8,
        };
    }

    public function isBinary(): bool
    {
        return str_ends_with($this->value, 'iB');
    }

    /**
     * Canonical exact factors. Values outside the signed 32-bit range
     * are decimal strings, so neither native width loses the coefficient.
     */
    private const array FACTORS = [
        'B' => 1,
        'kB' => 1_000,
        'MB' => 1_000_000,
        'GB' => 1_000_000_000,
        'TB' => '1000000000000',
        'PB' => '1000000000000000',
        'EB' => '1000000000000000000',
        'ZB' => '1000000000000000000000',
        'YB' => '1000000000000000000000000',
        'KiB' => 1_024,
        'MiB' => 1_048_576,
        'GiB' => 1_073_741_824,
        'TiB' => '1099511627776',
        'PiB' => '1125899906842624',
        'EiB' => '1152921504606846976',
        'ZiB' => '1180591620717411303424',
        'YiB' => '1208925819614629174706176',
    ];

    /** Nearest native representation of the exact unit factor. */
    public function multiplier(): int|float
    {
        return self::FACTORS[$this->value] + 0;
    }

    /** Exact positive decimal integer factor, including YB and YiB. */
    public function decimalMultiplier(): string
    {
        return (string) self::FACTORS[$this->value];
    }

    public static function fromLabel(string $label): self
    {
        $label = trim($label);
        if ($label === 'KB') {
            return self::KB;
        }

        return self::tryFrom($label)
            ?? throw new \ValueError("Unrecognised byte unit: '$label'.");
    }

    /** Chooses a display unit within the requested SI or IEC family. */
    public static function bestFit(int|float $bytes, bool $binary = true): self
    {
        if (!is_finite($bytes)) {
            throw new \InvalidArgumentException('Byte size must be finite.');
        }

        $bytes = abs($bytes);
        $units = $binary
            ? [self::YIB, self::ZIB, self::EIB, self::PIB, self::TIB, self::GIB, self::MIB, self::KIB]
            : [self::YB, self::ZB, self::EB, self::PB, self::TB, self::GB, self::MB, self::KB];
        foreach ($units as $unit) {
            if ($bytes >= $unit->multiplier()) {
                return $unit;
            }
        }

        return self::B;
    }
}
