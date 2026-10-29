# PHP formatting and verification

The workspace [AGENTS.md](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/AGENTS.md#shared-php-formatting-across-plugins>)
owns the owner's style. The October 28 adoption applies to Logical Forms PHP,
including its copied Settings module, examples and owned tests/tools. It does not
apply a reformat to Logical Profiles or other plugins.

Runtime PHP also follows the shared explicit-branch and no-arrow-function
preferences: strict if/elseif/else instead of match, and local loops, named
callbacks or regular closures with explicit captures instead of fn. These are
reviewed code changes, not automatic whitespace fixes. Preserve key/order and
callback lifetimes; existing anonymous functions and development tests/tools are
outside the authorized runtime-arrow pass.

The subsequent hook pass requires named methods for owned WordPress action/filter
and admin-menu callbacks. Keep exact hook identities, priority/argument counts,
per-instance contexts and temporary-hook cleanup. Non-hook closures and tests are
unchanged. This semantic refactor is reviewed manually rather than auto-fixed.

## Commands and configuration

```sh
composer phpcbf
composer phpcs
composer format-tests
```

The root scripts delegate to the tooling Composer project. tools/format.php runs
the two appropriate jobs using argument arrays, with no shell interpolation:

- Runtime PHP keeps the full WordPress ruleset from tools/phpcs.xml.dist, including
  its existing PSR-4 filename and short-array exceptions.
- Standalone CLI tests/tools use tools/phpcs-formatting.xml.dist for the same array,
  whitespace and custom layout rules. Their existing test-only database/filesystem,
  loose-comparison and diagnostic code is not rewritten as production web code.

The runtime ruleset imports that formatting ruleset, so both use the same custom
rules and 200-column soft condition limit. No runtime security/validation rule was
removed. A successful apply command accepts PHPCBF's normal fixed/no-change exit
codes; check mode succeeds only when both jobs pass. Dependencies, generated
assets and other plugins are outside the formatting targets.

## Current layout

Use [] syntax. Keyed arrays with multiple items are multiline; readable simple
lists, single-item arrays and ordinary callback pairs may stay inline. Multiline
arrays retain tabs, aligned keys and trailing commas. Conditions, foreach iterables
and array operations use descriptively named multi-item arrays declared beforehand.
Fixed reused lists belong before their loop; loop-dependent values stay in scope.
Consecutive declarations stay together, followed by a blank line before if/foreach.

```php
$seen = [];
$areas = [
	'confirmations',
	'notifications',
	'integrations',
];

foreach ( $areas as $area ) {
	process_area( $area );
}
```

Readable short/medium conditions stay inline. In particular, extracting an array
must not leave in_array()/array_diff() argument lists unnecessarily expanded.

```php
if ( in_array( $mode, $allowed_modes, true ) ) {
	process_mode( $mode );
}

if ( array_diff( array_keys( $settings ), $allowed_settings_keys ) || ! isset( $settings[ $key ] ) ) {
	return false;
}
```

Only genuinely long compound checks wrap: one outer logical predicate per line,
leading operators and a separate closing parenthesis. Nested grouping, operand
order and short-circuit guards remain unchanged. The soft limit is evaluated after
compacting ordinary calls. Comments, heredocs and callback bodies are not flattened
as if they were simple arguments. Callback bodies are checked in their own scope;
returned configuration arrays do not become caller-level allowlists.

## Custom sniffs and safety

- OwnerSpacing preserves blank lines around complete control blocks and template
  boundaries.
- ArrayExpression requires extracted multi-item arrays in control/list expressions;
  it safely compacts ordinary single-item/callback literals where appropriate.
- CompactArrayCall removes leftover argument-per-line whitespace from simple array
  operations that now receive named arrays.
- DeclarationSpacing removes blank lines between adjacent local declarations,
  retaining comments and documented member spacing.
- LongCondition compacts readable checks and wraps only long compound checks.

Array extraction is intentionally a non-fixable diagnostic: a whitespace fixer
must not invent local variables, move guarded reads, change callback capture or
reorder function calls. Review scope and evaluation order, then declare the named
array explicitly. Do not introduce eager boolean temporaries as a formatting fix.

The formatter regression suite uses the actual PHPCS/PHPCBF commands, checks
allowed/rejected shapes, the owner's three short-condition examples, declaration
grouping, nested callbacks and independent callback scopes, repeated-pass stability,
syntax grouping and executable output/short-circuit/template preservation.

For this adoption only, tools/verify-formatting.php compares before/after syntax
trees using the private reviewed extraction manifest. It inlines only recorded new
array variables and removes their declarations before comparing all original PHP
syntax, including literal HTML. It does not prove arbitrary expression hoisting
safe: the extraction's evaluation scope still requires review. New formatter code
is deliberately excluded from the old-runtime equivalence claim.

See the [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/coding-style-2026-10-28/REPORT.md>)
for exact results, preservation and the review diff.
