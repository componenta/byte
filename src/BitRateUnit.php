<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Componenta\Stdlib\Internal\QuantityOperands;
use Componenta\Stdlib\Internal\RateFactors;

/**
 * Data-transfer rate units.
 *
 * Internal BitRate values are stored in bits per second. Each enum case exposes
 * a factor that converts a value in that unit to bits per second.
 *
 * Naming convention:
 *  - bps / Kbps / Mbps / Gbps / Tbps are bit-based units.
 *  - Bps / KBps / MBps / GBps / TBps are byte-based units.
 *
 * Decimal SI scaling is used: 1 Kbps = 1,000 bps, 1 KBps = 8,000 bps.
 */
enum BitRateUnit: string
{
    case BPS  = 'bps';
    case KBPS = 'Kbps';
    case MBPS = 'Mbps';
    case GBPS = 'Gbps';
    case TBPS = 'Tbps';

    case BPS_BYTE  = 'Bps';
    case KBPS_BYTE = 'KBps';
    case MBPS_BYTE = 'MBps';
    case GBPS_BYTE = 'GBps';
    case TBPS_BYTE = 'TBps';

    /** Returns the native representation of the bits-per-second factor. */
    public function bitsFactor(): int|float
    {
        return $this->decimalBitsFactor() + 0;
    }

    /**
     * Returns the exact decimal integer factor without narrowing.
     *
     * @return numeric-string
     */
    public function decimalBitsFactor(): string
    {
        return (string) RateFactors::BY_LABEL[$this->value];
    }

    /**
     * Whether this is a bit-based unit family case.
     */
    public function isBit(): bool
    {
        return match ($this) {
            self::BPS,
            self::KBPS,
            self::MBPS,
            self::GBPS,
            self::TBPS => true,
            default => false,
        };
    }

    /**
     * Whether this is a byte-based unit family case.
     */
    public function isByte(): bool
    {
        return !$this->isBit();
    }

    /**
     * Resolves a unit label, preserving the case of the bit/byte symbol.
     *
     * Accepted examples:
     *  - bps, bit/s, bits/s
     *  - kbps, kbit/s, kbits/s
     *  - mbps, mbit/s, mbits/s
     *  - Bps, byte/s, bytes/s
     *  - KBps, kB/s, KB/s
     *  - MBps, MB/s
     *
     * @throws \ValueError If the label is not recognised.
     */
    public static function fromLabel(string $label): self
    {
        // Canonical labels need no case or alias normalization.
        $canonical = self::tryFrom($label);
        if ($canonical !== null) {
            return $canonical;
        }
        $normalized = str_replace([' ', '_', '-'], '', QuantityOperands::trimWhitespace($label));
        if (preg_match('/\A([kKmMgGtT]?)([bB])(?:[pP][sS]|\/[sS])\z/', $normalized, $symbol) === 1) {
            // Preserve the bit/byte symbol while canonicalizing the prefix and suffix.
            return self::from(strtoupper($symbol[1]) . $symbol[2] . 'ps');
        }

        return match (strtolower($normalized)) {
            'bitps', 'bit/s', 'bits/s', 'bitsec', 'bit/sec', 'bits/sec' => self::BPS,
            'kbitps', 'kbit/s', 'kbits/s', 'kilobit/s', 'kilobits/s' => self::KBPS,
            'mbitps', 'mbit/s', 'mbits/s', 'megabit/s', 'megabits/s' => self::MBPS,
            'gbitps', 'gbit/s', 'gbits/s', 'gigabit/s', 'gigabits/s' => self::GBPS,
            'tbitps', 'tbit/s', 'tbits/s', 'terabit/s', 'terabits/s' => self::TBPS,

            'byteps', 'byte/s', 'bytes/s', 'bytesec', 'byte/sec', 'bytes/sec' => self::BPS_BYTE,
            'kbyte/s', 'kbytes/s', 'kilobyte/s', 'kilobytes/s' => self::KBPS_BYTE,
            'mbyte/s', 'mbytes/s', 'megabyte/s', 'megabytes/s' => self::MBPS_BYTE,
            'gbyte/s', 'gbytes/s', 'gigabyte/s', 'gigabytes/s' => self::GBPS_BYTE,
            'tbyte/s', 'tbytes/s', 'terabyte/s', 'terabytes/s' => self::TBPS_BYTE,

            default => throw new \ValueError("Unknown bit-rate unit label: {$label}"),
        };
    }

    /**
     * Chooses the best display unit for a raw bits-per-second value.
     *
     * @param bool $bitFamily true = use bps/Kbps/Mbps..., false = use Bps/KBps/MBps...
     */
    public static function bestFit(int|float $bitsPerSecond, bool $bitFamily = true): self
    {
        if (!is_finite($bitsPerSecond) || $bitsPerSecond < 0) {
            $value = is_nan($bitsPerSecond) ? 'NAN' : (string) $bitsPerSecond;
            throw new \InvalidArgumentException(
                "Bit-rate value must be >= 0, {$value} given."
            );
        }

        $units = $bitFamily
            ? [self::BPS, self::KBPS, self::MBPS, self::GBPS, self::TBPS]
            : [self::BPS_BYTE, self::KBPS_BYTE, self::MBPS_BYTE, self::GBPS_BYTE, self::TBPS_BYTE];

        $best = $units[0];

        foreach ($units as $unit) {
            if ($bitsPerSecond >= $unit->bitsFactor()) {
                $best = $unit;
            } else {
                break;
            }
        }

        return $best;
    }

    /**
     * Human-readable canonical label.
     */
    public function label(): string
    {
        return $this->value;
    }
}
