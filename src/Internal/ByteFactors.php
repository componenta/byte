<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Internal;

use Componenta\Stdlib\ByteUnit;

/**
 * @internal Exact storage-unit coefficients shared by the enum and parsers.
 * Wide coefficients use decimal strings to preserve them on both native widths.
 */
final class ByteFactors
{
    private function __construct() {}

    public const string KILOBYTE_ALIAS = 'KB';
    public const ByteUnit KILOBYTE_UNIT = ByteUnit::KB;
    private const int KILOBYTE_FACTOR = 1_000;

    public const array BY_LABEL = [
        ByteUnit::B->value => 1,
        self::KILOBYTE_UNIT->value => self::KILOBYTE_FACTOR,
        self::KILOBYTE_ALIAS => self::KILOBYTE_FACTOR,
        ByteUnit::MB->value => 1_000_000,
        ByteUnit::GB->value => 1_000_000_000,
        ByteUnit::TB->value => '1000000000000',
        ByteUnit::PB->value => '1000000000000000',
        ByteUnit::EB->value => '1000000000000000000',
        ByteUnit::ZB->value => '1000000000000000000000',
        ByteUnit::YB->value => '1000000000000000000000000',
        ByteUnit::KIB->value => 1_024,
        ByteUnit::MIB->value => 1_048_576,
        ByteUnit::GIB->value => 1_073_741_824,
        ByteUnit::TIB->value => '1099511627776',
        ByteUnit::PIB->value => '1125899906842624',
        ByteUnit::EIB->value => '1152921504606846976',
        ByteUnit::ZIB->value => '1180591620717411303424',
        ByteUnit::YIB->value => '1208925819614629174706176',
    ];
}
