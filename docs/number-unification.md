# Byte / Number consolidation

Baseline Byte: `66267144eda55a1eed7bfd1b45aab9ce02467308`. Candidate Number: `0737e69f91026f68e63ff30adea0584c60e0432d` (the current Filter/Number unification revision). Work on the separate unification branch; no release or main merge.

## Ownership

- Number: finite native ordering, extrema, exact decimal parsing and eventually scalar arithmetic, aggregation and numeric sequences.
- Byte: information units, signed size and nonnegative transfer-rate invariants, unit labels, exact decimal/IEC scaling and transfer formulas.

Delete the redundant local NumericComparison class, not an alias. Both quantities and the still-local range adapter use Number's exact native comparator, not decimal-text ordering. Extrema use the existing aggregate contract (first equal operand retains its type). Whole-byte parsing delegates final integrality and integer range checks to NumberParser after specialized unit scaling. Retain the 512-byte input bound, unit grammar, sign policy and error translation.

## Next slices

The existing Number checked-integer arithmetic cannot directly replace Byte's promoting quantity arithmetic. Mixed integral inputs, large finite means, cancellation, exact integral quotient and bounded materialization need explicit shared contracts without duplicated arithmetic kernels. NumericSequence's homogeneous factories do not cover every mixed quantity progression; do not cast large integer endpoints to floats just to reuse them. Consolidate these in Number in a separate candidate branch, preserving existing Number/Filter semantics.

CI uses the exact candidate source and stable dependency resolution with root-only local fixture metadata. The committed manifest requires ^1.2; the fixture version is provisional, not a publication claim. Tests assert public Byte/BitRate behavior, not Number's implementation. All acceptance requires actual CI results.

## Shared scalar and aggregate arithmetic

The candidate Number source is now `56d4f4d7b87c98493c17200e46ed9aa1b90421ac` on `refactor/unify-byte-number`, based on the unchanged Filter/Number branch. Byte removes its redundant local NumericArithmetic class. NativeMath owns the shared checked/promoting operations and rounding; NumericAggregate owns summation and exact mean in both result modes. BitRate's bespoke integer-product cancellation is replaced by the exact shared product quotient; the dimension-specific formula (rate × seconds / 8) and the transfer-time formula (bytes × 8 / rate) stay with the quantities. Exact numeric range narrowing also uses NumberParser. No copy of the old arithmetic helper or aliases are retained. The bounded materialization algorithm and exact decimal unit scaling are the remaining independent implementations; they are not yet unified. Verify PHP 8.4/8.5 and unchanged Number/Filter contracts before acceptance.

## Simplified shared result policy

Use the exact Number revision `a3af0e4a43304df3ad9a953f0ae5bc23896870c8`. The quantity adapter selects `NativeResultMode::PreferInteger` (the renamed explicit representation policy). Number's strict default remains unchanged. Checked integer arithmetic and explicit finite promotion now share the same IntegerMath operations; the earlier checked-only names are removed, with no aliases. The quantity methods and dimensions are unchanged. Expected integer overflow, an overflowing intermediate transfer product, integer rounding promotion, and nullable integral normalization no longer use exception-driven control flow in NativeMath/NumberParser. Existing Byte contract tests retain their expectations. Acceptance requires a fresh exact-source CI run.

The shared overflow dispatcher was factored into one typed IntegerMath boundary at `a6ed4eb0fcc2a1558167f28c19440f3bb03ccda6`. The actual PHP operator result can be an integer or a float; an overflowing float is discarded and the exact binary64 result is reconstructed from the original operands. The checked default still throws on overflow. PHPStan MAX passed at that Number revision without exclusions. The paired benchmark compares the former Byte `5e5391e5a2351ad868114b6760780ecde2ae071d` / Number `56d4f4d7b87c98493c17200e46ed9aa1b90421ac` with the current Byte and exact new Number source on the same runner. It checks actual public results and types, uses fresh processes, deterministic inputs, warmup and seven alternating samples per variant. It reports medians and raw measurements; no unsupported performance threshold or release is implied.

### First paired comparison and fast-path correction

[First comparison](https://github.com/componenta/byte/actions/runs/48783674932) of `a6ed4eb0fcc2a1558167f28c19440f3bb03ccda6` versus the pre-refactor baseline passed every exact result check. Median ns/op (before / after):

| Scenario | PHP 8.4.28 | PHP 8.5.13 |
|---|---:|---:|
| Checked IntegerMath add | 75.0 / 159.9 | 89.0 / 191.6 |
| Number add | 405.1 / 429.1 | 469.7 / 502.6 |
| Native mixed integral add | 405.0 / 425.1 | 486.8 / 522.8 |
| Native mixed fractional add | 1074.9 / 590.6 | 1336.9 / 719.4 |
| Native add overflow | 4810.0 / 3911.1 | 5188.1 / 4533.2 |
| Transfer with intermediate overflow | 6167.0 / 5343.9 | 7005.8 / 6291.6 |
| Rejected fractional native integer parse | 464.5 / 121.6 | 546.1 / 154.9 |
| Successful native integer parse | 63.3 / 84.3 | 75.5 / 102.3 |

The initial common dispatcher slowed successful checked integer operations and is not accepted as a performance improvement across the board. The new exact Number revision `1b57a300a29f8cd066ba1b30e38740738290384c` invokes the overflow-only dispatcher only after a nullable probe of the actual native integer result. This preserves the typed PHP boundary without analyzer exclusions; a rejected float result cannot be cast back into a native integer. Native parser entry points return an existing int directly and mixed operand normalization probes only the float. The next comparison retains the same original baseline, scenario inputs, validation and paired methodology. Existing tests and static-analysis gates remain unchanged.

### Default-mode resolution

The second paired comparison of `1b57a300a29f8cd066ba1b30e38740738290384c` still identified a regression in the direct checked integer API. Local PHP 8.4.24 measurements of minimal equivalent hot-path functions isolated a substantial cost of the enum-case default expression (without CLI OPcache: old 66.8 ns, enum default + probe 125.5 ns, explicit enum + probe 76.9 ns, nullable default + probe 69.0 ns). This is a microbenchmark of isolated functions, not a package throughput claim.

Number `60cddca2f3628c7c69b82daab1849844a23dc000` uses null as the native default for the result-mode parameter. Null and explicit Checked have identical semantics; only PreferInteger permits promotion. The same operations, typed integer probe, shared exact overflow handling, and Number/Byte contracts remain. The Number contract suite additionally verifies both strict forms. Byte's CI and paired benchmark pin this exact revision. The benchmark includes checked add/subtract/multiply and explicit-mode NativeMath dispatch and executes with both CLI OPcache disabled and enabled (JIT disabled); actual worker status is verified. Existing benchmark cases and independent expected results are retained.

### Measured effect of the nullable strict default

[Paired benchmark](https://github.com/componenta/byte/actions/runs/48785147068) passed on both PHP versions, with CLI OPcache disabled and enabled. Median ns/op (before / after):

| Scenario | PHP 8.4 off | PHP 8.4 on | PHP 8.5 off | PHP 8.5 on |
|---|---:|---:|---:|---:|
| IntegerMath add | 77.3 / 82.2 | 73.4 / 80.5 | 70.8 / 73.4 | 70.5 / 74.8 |
| Number add | 420.5 / 314.4 | 366.5 / 310.6 | 365.1 / 280.2 | 319.9 / 271.0 |
| Native mixed fractional add | 1122.8 / 562.9 | 1039.8 / 507.8 | 1002.2 / 518.9 | 900.9 / 464.0 |
| Integer parser rejects fraction | 474.3 / 125.6 | 465.1 / 117.6 | 383.6 / 129.7 | 364.8 / 117.6 |
| BitRate transfer overflow | 6275.4 / 5313.0 | 6037.1 / 4969.4 | 5490.5 / 4872.4 | 5204.9 / 4571.6 |

Byte CI passed with 119 tests / 434 assertions; Number contract tests on PHP 8.4 and 8.5 passed (8.5: 771 tests / 92,421 assertions), including PHPStan MAX. The direct arithmetic API still showed a small residual overhead, not the previous doubling. A local isolated signed-bound experiment on PHP 8.4.24 measured a direct range guard as faster than the nullable native-type probe for addition and subtraction, but division-based multiplication guards were slower. Number `dff9699c64f72b9673733b305798cbb049bdc186` therefore uses signed-bound checks for add/subtract and retains the native product probe. The local experiment checked 225 signed boundary pairs per operation against native PHP integer/overflow behavior. The exact candidate is verified by the unchanged paired benchmark and integration workflow before acceptance. No claim of complete mutation or release readiness.

### Control audit: exact scaled quotients and decimal rate literals

The control review found the exact product/quotient kernel duplicated in NativeMath and Binary64Arithmetic. Number now uses one kernel for the shared native math and Percentage operations, retaining the native integer fast path, exact integral quotient preference, and signed floating zero. The audit also reproduced premature rounding of transfer-rate literals: `1.001 Kbps` returned 1000.9999999999999, `1.001 KBps` returned 8007.999999999999, and `9007199254740.802 Kbps` returned 9007199254740803.0 instead of 9007199254740802.0. The test-only [RED run](https://github.com/componenta/byte/actions/runs/48786521734) recorded four failing precision cases and 119 existing passes. Number candidate `22273fc5c5b3f9353b11060fa422a7b3738028c5` scales decimal coefficients before native conversion; BitRate delegates to it with the exact positive decimal unit factor. Native integer lexemes prefer int, fractional or exponent lexemes retain float, and the previous acceptance of finite underflow to zero remains explicit. The grammar and unit labels are unchanged. The rest of Byte's decimal scaling and NumericRange remain separate pending their own controlled migration. No release authorized.

### Byte literal and quotient follow-up

The [test-only RED run](https://github.com/componenta/byte/actions/runs/48789665995) reproduced premature decimal rounding in `1.001e0 kB` and native quotient rounding for 9,007,199,254,740,995 bytes. Number `725ce82753c159ff51ad7d190440bf2a413b123d` shares exact coefficient/exponent transformation between `scaleDecimal()` and `scaleDecimalToInt()`. Byte uses an exact decimal unit factor for its general and whole-byte string paths. The old local 1024 coefficient multiplier and integer exponent expansion are removed; the 512-byte whole-input limit, nonnegative domain, and unit grammar remain. BitRate's unitless numeric strings also delegate to Number. Byte and BitRate formatting and numeric unit division use one conversion path each and the shared native division. Float inputs retain float result representation; native integer inputs prefer an exact integer quotient where possible. Exact rational oracles are independent of the implementation. Numeric factories and conversion of a native value through the inexact YB floating multiplier remain separate follow-up concerns; do not claim all native unit factors are exact. No release authorized.

### Bounded sequence consolidation

The [test-only RED run](https://github.com/componenta/byte/actions/runs/48790994406) reproduced double rounding in `Byte::range(-0.3, 0.3, 0.1)` on PHP 8.4 and 8.5: the fourth term was 2^-54 rather than the independently calculated exact 2^-55. Number `313964161375251b0b5a7df4be79c1ac97bed8ad` now supplies the bounded ascending sequence using the same exact accumulator as its homogeneous floating sequence, and shares the integer traversal. It supports mixed native endpoints/steps and validates the bound before the first term. Byte and BitRate preserve their public ascending range and 1,000,000-element materialization limit while delegating the numeric progression. Local NumericRange is deleted. The three direct tests of that internal helper are relocated to the public Number sequence contract with their same boundary values; Byte public materialization tests remain. No release authorized. Numeric YB factory/quotient factors are a separate open precision item.

The first bounded-sequence integration [CI](https://github.com/componenta/byte/actions/runs/48791328389) passed on PHP 8.4 and 8.5. Follow-up Number revision `40a01ba37066334e65da145e78d3a73409ca9867` rejects rounding behind the current value for mixed native sequences (the exact next term after 18,014,398,509,481,985 with step 0.25 rounds to 18,014,398,509,481,984.0). The independent rational calculation reproduces the direction violation, and a public Number regression test is present; its test-only CI was still queued when the guard was corrected. The paired benchmark now includes equivalent 64-element integer and 65-element exactly representable fractional Byte materializations, with full result/type validation. Acceptance of the final pinned revision requires new CI and comparison results. The benchmark is not an oracle for decimal progressions whose old implementation was numerically wrong.

### Exact-grid performance follow-up

[Prior comparison](https://github.com/componenta/byte/actions/runs/48792057353) showed 64-element integer materialization improved, but 65-element exactly representable fractional materialization regressed (PHP 8.5 with OPcache: 49,531.5 → 170,052.3 ns; PHP 8.4 with OPcache: 51,958.1 → 169,159.5 ns). Number revision `c604097bed1a90e79a73452d3c2ffd6c2d640d27` adds a mathematically bounded binary-grid fast path: native addition is used only when both homogeneous float endpoints guarantee that every in-range progression term is exactly representable. Existing exact-dyadic arithmetic remains for other cases, including all mixed inputs. No approximate epsilon, change of rounding contract, or replacement of the prior baseline. Additional Number contract cases exercise exact grid endpoints, both directions, and a step immediately outside the exact representability interval. The paired workflow and full Byte suite pin the candidate. Acceptance requires actual results; large SI factor precision remains open.

### Exact native SI conversion and factory consolidation

The [test-only RED run](https://github.com/componenta/byte/actions/runs/48793899928) reproduced YB native conversion errors on PHP 8.4/8.5. Exact Python rational references: 9 × 10^24 → binary64 `451dc74be914d16b`; 1 / 10^24 → `3af357c299a88ea7`. The approximate native YB multiplier is below the exact mathematical coefficient. Number `63b73eaaff3546bea794e0fa5018cb6e5ac38d96` adds exact decimal power scaling with the shared dyadic arithmetic and bounded exponent handling. All Byte SI factories/quotients now delegate to that method; IEC conversion uses the existing exact native factor. BitRate's numeric factories share its general factory and NativeMath. No duplicated numerical multiplication algorithm is retained. The public numeric multiplier itself remains a representable native value, not an arbitrary precision contract. The exact-grid optimization was verified by [CI](https://github.com/componenta/byte/actions/runs/48793172340) and [paired benchmarks](https://github.com/componenta/byte/actions/runs/48793172420), including PHP 8.5 with OPcache: integer materialization −36.5%, exact fractional materialization −32.8%. Full fresh CI is required for the new pinned revision. No release authorized.

### Independent conversion audit

The exact Number candidate `63b73eaaff3546bea794e0fa5018cb6e5ac38d96` passed its existing native 32-bit PHP 8.4 contract job, both PHP 8.4/8.5 suites, static analysis and coverage. Full mutation results remain separate. Add a dedicated Python Fraction oracle that compares public native results, signed-zero bit patterns, type and domain failures for exact SI/IEC and transfer-rate factors, decimal literals, whole-byte conversion and Number's exact decimal powers (including extreme exponents). Each worker validates the actual PHP width and source root; 32-bit execution uses the same official linux/386 PHP CLI as Number. Exact integral conversions from native integers are expected to retain int when representable, including zero across every factor. Float input retains float and Byte storage normalizes signed zero. This explicit representation expectation may expose pre-existing inconsistencies; mismatches are reported, not silently normalized. The existing paired benchmark adds eight comparable numeric factory, parser and quotient scenarios with independent literal expectations. No production source, gate, release or unrelated branch is changed by this audit commit.

The first independent oracle [RED run](https://github.com/componenta/byte/actions/runs/48795645110) executed 153,032 cases: 52,178 on each 64-bit PHP version and 48,676 on actual native 32-bit PHP. Exactly 24 failures concerned representation of native integer zero (four per 64-bit run; sixteen on 32-bit). All other oracle results, including the extreme decimal powers, matched the exact rational reference. Quantity adapters now preserve integer zero even when their positive integral unit factor is represented as a float, without altering the generic mixed-operand policy in Number. Floating zero retains its type; signed zero remains preserved for BitRate and normalized when stored by Byte. The Pest regression covers every public unit, including precision arguments. A new complete oracle result is required for acceptance.

### Conversion hot-path optimization

The previous accepted [conversion oracle](https://github.com/componenta/byte/actions/runs/48796052488) checked 153,032 cases without mismatches. [Paired benchmark](https://github.com/componenta/byte/actions/runs/48796052592) exposed costs of repeated parser normalization and native arithmetic dispatch. Number `902a4ddace61813b4e17b7047d7a5b1e4d75a048` reuses validated scaled coefficient/scale parts for integer conversion, avoids revalidating short internally constructed decimal strings, uses native integer multiplication only when decimal coefficient lengths prove the product fits, and shortens the ordinary product/quotient path. All long literals and potentially lossy arithmetic retain the original exact fallbacks. Byte's fixed unit multipliers are native literals with the correct representation on both widths. Only YB requires the separate exact decimal-power kernel: every other supported factor is exactly representable. Existing native integer inputs skip redundant finite checking during Byte construction, and float inputs use Number's implicit strict default. The oracle, Pest and paired benchmark workflows pin the new candidate; no numerical acceptance condition is weakened. No release authorized.
