# Componenta Byte

Information-size and transfer-rate value objects.

The package contains:

- `Byte` for data sizes stored internally as bytes
- `ByteUnit` and `InformationUnit` enums for unit metadata
- `BitRate` for transfer rates stored internally as bits per second
- `BitRateUnit` for bit/byte-per-second labels and conversion factors

## Installation

```bash
composer require componenta/byte
```

## Related Packages

Uses `componenta/number` for exact native comparison, scalar arithmetic, rounding, numeric aggregates, exact transfer ratios, and exact whole-byte conversion after unit scaling. Byte owns information-size and transfer-rate semantics, not general numeric ordering. The unification branch verifies the exact unpublished Number candidate in CI; see [integration notes](docs/number-unification.md).

| Package | Why it may be used nearby |
|---|---|
| `componenta/duration` | Transfer-time calculations pair naturally with typed durations. |
| `componenta/validation` | Can validate user input before creating `Byte` or `BitRate`. |
| `componenta/config` | Can store upload or bandwidth limits that are later converted to value objects. |

## Byte Usage

```php
use Componenta\Stdlib\Byte;

$size = Byte::mib(1.5);

(string) $size;        // "1.5 MiB"
$size->toBits();       // 12582912
$size->to('KiB', 2);    // formatted string
$size->getValue('MiB'); // numeric value in mebibytes
```

`Byte` accepts numeric values and human-readable strings:

```php
$a = Byte::fromHumanReadable('10 MB');
$b = Byte::fromBits(8_000);
$c = Byte::from(2, 'GB');
```

Plain decimal strings with SI units are scaled before conversion to `float`. For example, `Byte::fromHumanReadable('1.001 kB')->value` is `1001.0`. Integer inputs and integer strings keep integer results when the value, unit multiplier and result fit the native `int` range. Scientific notation and other floating-point inputs are subject to PHP floating-point precision. Use `Byte::parseWholeBytes()` for exact, nonnegative native integer counts.

## Byte Operations

`Byte` supports:

- comparison: `compare`, `equalTo`, `lessThan`, `greaterThan`, range checks
- arithmetic: `increment`, `decrement`, `multiply`, `divide` (scalar), `ratio` (size-to-size), `modulo`, `abs`
- aggregation: `sum`, `average`, `maximum`, `minimum`
- transfer estimates: `getTransferTime`, `getFormattedTransferTime`

Range generation is capped internally to avoid accidental huge allocations.

## Bit Rate Usage

```php
use Componenta\Stdlib\BitRate;
use Componenta\Stdlib\Byte;

$rate = BitRate::mbps(80);

$seconds = Byte::mb(10)->getTransferTime($rate);
$amount = $rate->calculateTransferAmount(1);
```

`BitRate` supports both bit and byte transfer units:

```php
BitRate::fromHumanReadable('80 Mbps');
BitRate::fromHumanReadable('10 MBps');
BitRate::kilobytesPerSecond(512);
```

## Unit Rules

- `Byte` supports SI decimal units (kB, MB, GB) and IEC binary units (KiB, MiB, GiB). The unqualified factories kb/mb/gb use SI; kib/mib/gib use IEC. Automatic display selects IEC units. Lowercase b denotes bits, not bytes.
- `BitRate` uses decimal transfer units based on 1000.
- `BitRate` stores its internal value as bits per second.
- `Mbps` and `MBps` are different labels: megabits per second vs megabytes per second.

## Serialization

`BitRate` implements `JsonSerializable`. `Byte` implements `Stringable` and exposes explicit conversion methods for numeric values and formatted strings.

Comparison is exact within PHP's numeric representation; BitRate::approximatelyEquals() is explicitly opt-in. Nonfinite numeric input is rejected. Values beyond exact integer representation use floating-point approximation. Byte::compare() accepts one operand; collection predicates are separate. Transfer times and amounts require nonnegative sizes, rates and durations. The unused language argument was removed.

`Byte::parseWholeBytes(int|string $size): int` converts exact nonnegative byte counts, including fractional SI/IEC units that yield whole bytes. It rejects fractional byte results, overflow, negative counts and malformed units without floating-point rounding. Literals are limited to 512 bytes.

Scalar and aggregate arithmetic uses Number's explicit `NativeResultMode::PreferInteger` result mode: preserve exact native integral results where applicable, allow a finite float when integer range is exceeded, and round fractional results from the represented operands. Integer overflow in intermediate transfer products is not a reason to reject a finite final ratio. Shared Number arithmetic errors propagate, except where the quantity API translates a finite-result failure to its domain exception. Existing signed-size and nonnegative-rate validation remains in Byte/BitRate.

The shared Number result mode retains integer precision where possible without catching overflow exceptions to choose the representation.

Byte and BitRate parse decimal and scientific size/rate literals through Number's exact decimal scaling, before rounding to the native representation. Whole-byte parsing uses the same scale without any floating conversion. Numeric unit quotients use the shared native arithmetic. The public `ByteUnit::decimalMultiplier()` exposes the exact factor even when the ordinary multiplier cannot represent it exactly in binary64.

Byte and BitRate ranges delegate to Number's bounded native sequence. The limit of 1,000,000 materialized values is retained; the shared sequence checks the limit before yielding and rounds each floating term from the exact represented progression. The separate local numeric range algorithm has been removed.

Numeric factories and unit conversions now use Number's native arithmetic, with exact decimal powers for SI sizes (including YB) and exactly representable binary factors for IEC sizes and transfer rates. The numeric multiplier API still exposes the nearest native representation; exact calculations no longer use an approximate YB multiplier. Native floating inputs retain float representation, and native integers retain exact integral results when possible.

`BitRate::parse()` resolves a rate object, native number, unitless decimal string, or labeled rate string to its finite nonnegative bits-per-second value. All rate operands, including `Byte::getTransferTime()`, use this parser. Unitless scientific notation is normalized by Number before narrowing, even when a long coefficient and exponent cancel. Zero rates remain invalid for transfer-time calculations.

Named BitRate factories accept an optional `displayUnit`. Omitting it or passing `null` selects the factory’s own unit. String conversion automatically chooses the scale within that unit’s bit or byte family. For example, `BitRate::bps(2_000_000)` formats as `2 Mbps`. Use `$rate->toString(BitRateUnit::BPS)` to force bps.

Size and rate literals and unit labels accept surrounding ASCII whitespace and reject NUL bytes. A negative decimal rate such as `'-1e-9999'` is invalid even when it would round to zero. A unitless `'-0'` represents zero.

`Byte::inRanges()` and `BitRate::inRanges()` take inclusive pairs `[min, max]`. Every pair must have exactly two entries indexed by 0 and 1, including pairs after a match. For an empty list `Byte::MODE_ANY` returns `false` and `Byte::MODE_ALL` returns `true`.

## Migration

| Removed call | Current call |
|---|---|
| `$size->toString()` on Byte | `(string) $size` |
| `BitRate::ofBps($value)` | `BitRate::bps($value, BitRateUnit::MBPS)` |
| `$rate->estimateFileSize($seconds)` | `$rate->calculateTransferAmount($seconds)` |

If you already specify a display unit, pass it as the second argument to `bps()`. `BitRate::toString()` still accepts formatting options.
