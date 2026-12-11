#!/usr/bin/env python3
"""Independent exact rational oracle for Number scaling and quantity conversions.

This verifies public values, types, signed zero, finite-range errors and exact
whole-byte rejection on the actual native integer width. Expectations are
computed from the mathematical unit definitions and Python Fraction, never
from PHP's unit factors or the implementation under test.
"""
import argparse
from fractions import Fraction
import json
import math
from pathlib import Path
import random
import struct
import subprocess
from collections import Counter

ROOT = Path(__file__).resolve().parents[1]
BYTE = dict(zip(('B', 'kB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'),
                (1000**i for i in range(9))))
BYTE.update(zip(('KiB', 'MiB', 'GiB', 'TiB', 'PiB', 'EiB', 'ZiB', 'YiB'),
                (1024**i for i in range(1, 9))))
RATE = dict(zip(('bps', 'Kbps', 'Mbps', 'Gbps', 'Tbps'),
                (1000**i for i in range(5))))
RATE.update(zip(('Bps', 'KBps', 'MBps', 'GBps', 'TBps'),
                (8 * 1000**i for i in range(5))))


def encode(value):
    if isinstance(value, int):
        return ['i', str(value)]
    if isinstance(value, float):
        return ['f', struct.pack('>d', value).hex()]
    return ['s', value]


def negative(value):
    if isinstance(value, float):
        return math.copysign(1, value) < 0
    return value < 0


def representation(value, integer, lo, hi, *, negative_zero=False, error='overflow'):
    if integer and value.denominator == 1 and lo <= value <= hi:
        return ['i', str(value.numerator)]
    try:
        rounded = float(value)
    except OverflowError:
        return ['e', error]
    if not math.isfinite(rounded):
        return ['e', error]
    if rounded == 0:
        rounded = -0.0 if value < 0 or negative_zero else 0.0
    return encode(rounded)


def native_cases(width, rng):
    lo, hi = -(1 << (width - 1)), (1 << (width - 1)) - 1
    ints = {lo, lo + 1, hi, hi - 1, -9, -1, 0, 1, 9, 1000, 1024}
    for power in (9, 10, 18, 19, 22, 23, 24, 31, 32, 52, 53, 54, 62):
        for delta in (-1, 0, 1):
            for sign in (-1, 1):
                n = sign * ((1 << power) + delta)
                if lo <= n <= hi:
                    ints.add(n)
    ints.update(rng.randint(lo, hi) for _ in range(80))

    # Deduplicate by actual representation, including both signs of zero.
    floats = {}
    def add(f):
        if math.isfinite(f):
            floats[struct.pack('>d', f)] = f
    for f in (0.0, -0.0, 0.1, -0.1, 0.125, -0.125, 1.0, 9.0,
              float.fromhex('0x1.fffffffffffffp1023'),
              -float.fromhex('0x1.fffffffffffffp1023')):
        add(f)
    for exponent in (-1074, -1073, -1022, -1000, -600, -300, -24, -1, 0, 24, 52, 53, 54, 100, 300, 600, 1000, 1023):
        value = math.ldexp(1.0, exponent)
        for f in (value, math.nextafter(value, 0.0), math.nextafter(value, math.inf)):
            add(f)
            add(-f)
    for _ in range(200):
        add(struct.unpack('>d', rng.getrandbits(64).to_bytes(8, 'big'))[0])
    return sorted(ints) + list(floats.values())


def cases(width):
    rng = random.Random(21763)
    lo, hi = -(1 << (width - 1)), (1 << (width - 1)) - 1

    def row(op, value, parameter, prefer, expected):
        return ([op, encode(value), parameter, prefer], expected)

    # Metadata is part of the public unit contract. The factors here are
    # mathematical definitions, not values retrieved from the PHP enums.
    for family, factors in (('byte', BYTE), ('rate', RATE)):
        for name, factor in factors.items():
            yield row(f'{family}-factor-native', 0, name, True,
                      representation(Fraction(factor), True, lo, hi))
            yield row(f'{family}-factor-decimal', 0, name, True, ['s', str(factor)])

    for value in native_cases(width, rng):
        exact = Fraction(value)
        integer = isinstance(value, int)
        neg = negative(value)
        for name, factor in BYTE.items():
            for op, result in (('byte-from', exact * factor), ('byte-to', exact / factor)):
                # Byte normalizes signed zero when storing a value; a
                # quotient of a negative nonzero byte count may underflow
                # to negative zero. A factory normalizes its result.
                expected = representation(result, integer, lo, hi, error='invalid')
                if op == 'byte-from' and expected[0] == 'f' and expected[1] in ('0000000000000000', '8000000000000000'):
                    expected = encode(0.0)
                if op == 'byte-to' and value == 0 and not integer:
                    expected = encode(0.0)
                yield row(op, value, name, True, expected)
        if value >= 0:
            for name, factor in RATE.items():
                for op, result in (('rate-from', exact * factor), ('rate-named', exact * factor),
                                   ('rate-to', exact / factor)):
                    expected = representation(result, integer, lo, hi, negative_zero=neg, error='invalid')
                    yield row(op, value, name, True, expected)

        else:
            for name in RATE:
                yield row('rate-named', value, name, True, ['e', 'invalid'])

        exponents = {-632, -631, -600, -325, -324, -309, -308, -24, -23, -22,
                     -19, -18, -10, -9, -1, 0, 1, 9, 10, 18, 19, 22, 23, 24,
                     308, 309, 324, 325, 600, 631, 632, rng.randint(-631, 631)}
        for exponent in sorted(exponents):
            result = exact * Fraction(10) ** exponent
            for prefer in (False, True):
                if integer and exponent > 0 and not prefer and not lo <= result <= hi:
                    expected = ['e', 'overflow']
                else:
                    use_integer = integer and (exponent >= 0 or prefer)
                    expected = representation(result, use_integer, lo, hi, negative_zero=neg)
                yield row('scale', value, exponent, prefer, expected)

    literals = ['0', '-0.0', '1', '9', '1.001', '1.001e0', '.125', '0.0009765625',
                '9007199254740.802', '9007199254740993', '1e-330', '1e308', '1e-1000',
                '999999999999999999999999999999', '1' + '0'*90 + '1e-90']
    # Exercise both sides of the binary exponent-shift shortcut. These
    # are exact decimal spellings of rational dyadic rounding boundaries,
    # not the rounded results produced by the PHP implementation.
    def decimal_dyadic(value):
        power = value.denominator.bit_length() - 1
        assert value.denominator == 1 << power
        return str(value.numerator * 5**power) + 'e-' + str(power)

    normal = Fraction(1, 1 << 1022)
    subnormal_step = Fraction(1, 1 << 1074)
    for offset in (-4, -2, -1, 0, 1, 2, 4):
        value = normal + offset * subnormal_step / 4
        literals.extend((decimal_dyadic(value), decimal_dyadic(-value)))
    # Binary64 finite/infinite rounding threshold. Shift it back by
    # several IEC factors; test at and on either side of the midpoint.
    overflow_midpoint = Fraction((1 << 1024) - (1 << 970))
    for shift in (0, 10, 20, 40, 50):
        midpoint = overflow_midpoint / (1 << shift)
        delta = Fraction(1 << (968 - shift))
        for value in (midpoint - delta, midpoint, midpoint + delta):
            literals.extend((decimal_dyadic(value), decimal_dyadic(-value)))
    for _ in range(160):
        coefficient = rng.randint(1, 10 ** rng.randint(1, 36) - 1)
        literal = f'{coefficient}e{rng.randint(-370, 310)}'
        literals.extend((literal, '-' + literal))

    # Additional plain decimal spellings exercise scale-before-rounding
    # without scientific notation. Separate PRNG keeps all prior cases intact.
    plain_rng = random.Random(42717)
    for _ in range(160):
        digits = str(plain_rng.randint(1, 10 ** plain_rng.randint(1, 36) - 1))
        position = plain_rng.randint(-350, 310)
        if position <= 0:
            plain = '0.' + '0' * (-position) + digits
        elif position >= len(digits):
            plain = digits + '0' * (position - len(digits)) + '.0'
        else:
            plain = digits[:position] + '.' + digits[position:]
        literals.extend((plain, '-' + plain))

    for literal in literals:
        exact = Fraction(literal)
        integer = not any(c in literal for c in '.eE')
        for name, factor in (BYTE | {'KB': 1000}).items():
            scaled = exact * factor
            expected = representation(scaled, integer, lo, hi, error='invalid')
            # Byte normalizes negative zero on storage, including a
            # nonzero negative decimal that underflows during conversion.
            if expected == ['f', '8000000000000000']:
                expected = ['f', '0000000000000000']
            yield row('byte-parse', literal, name, True, expected)
            whole = (['i', str(scaled.numerator)]
                     if len(literal + ' ' + name) <= 512 and scaled.denominator == 1 and 0 <= scaled <= hi
                     else ['e', 'invalid'])
            yield row('whole-parse', literal, name, True, whole)
        # Rate unit literals use unsigned syntax; negative zero is not a
        # valid labeled rate literal under the existing public grammar.
        if not literal.startswith('-'):
            for name, factor in RATE.items():
                yield row('rate-parse', literal, name, True,
                          representation(exact * factor, integer, lo, hi, error='invalid'))


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('number_root', type=Path)
    parser.add_argument('--width', type=int, required=True, choices=(32, 64))
    args = parser.parse_args()
    rows = list(cases(args.width))
    request = ''.join(json.dumps(case, separators=(',', ':')) + '\n' for case, _ in rows)
    result = subprocess.run(['php', str(ROOT / 'tools/verify-unit-conversion.php'), str(args.number_root.resolve())],
                            cwd=ROOT, input=request, text=True, capture_output=True, timeout=180, check=False)
    if result.returncode or result.stderr:
        raise RuntimeError(f'Oracle worker failed: {result.returncode}\n{result.stderr[-4000:]}')
    lines = result.stdout.splitlines()
    if not lines:
        raise RuntimeError('No oracle worker response')
    metadata = json.loads(lines[0])
    if metadata['width'] != args.width or len(lines) - 1 != len(rows):
        raise RuntimeError(f'Incorrect worker width or result count: {metadata}, {len(lines)-1}/{len(rows)}')
    mismatches = Counter()
    passed = Counter()
    for (case, expected), line in zip(rows, lines[1:]):
        actual = json.loads(line)
        if actual != expected:
            mismatches[case[0]] += 1
            if sum(mismatches.values()) <= 24:
                print('MISMATCH', json.dumps({'case': case, 'expected': expected, 'actual': actual}), flush=True)
        else:
            passed[case[0]] += 1
    print(json.dumps({'runtime': metadata, 'cases': len(rows), 'passed': dict(passed), 'mismatches': dict(mismatches)}), flush=True)
    if mismatches:
        raise SystemExit(1)


if __name__ == '__main__':
    main()
