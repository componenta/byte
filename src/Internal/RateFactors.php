<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Internal;

/**
 * @internal Exact unit coefficients shared by the enum and named rate factories.
 * Wide coefficients use decimal strings to preserve them on both native widths.
 */
final class RateFactors
{
    private function __construct() {}

    public const int BPS = 1;
    public const int KBPS = 1_000;
    public const int MBPS = 1_000_000;
    public const int GBPS = 1_000_000_000;
    public const string TBPS = '1000000000000';
    public const int BPS_BYTE = 8;
    public const int KBPS_BYTE = 8_000;
    public const int MBPS_BYTE = 8_000_000;
    public const string GBPS_BYTE = '8000000000';
    public const string TBPS_BYTE = '8000000000000';

    public const array BY_LABEL = [
        'bps' => self::BPS,
        'Kbps' => self::KBPS,
        'Mbps' => self::MBPS,
        'Gbps' => self::GBPS,
        'Tbps' => self::TBPS,
        'Bps' => self::BPS_BYTE,
        'KBps' => self::KBPS_BYTE,
        'MBps' => self::MBPS_BYTE,
        'GBps' => self::GBPS_BYTE,
        'TBps' => self::TBPS_BYTE,
    ];
}
