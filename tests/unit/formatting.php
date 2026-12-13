<?php
/**
 * Exercise actual formatter diagnostics, fix stability and observable PHP output.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- Standalone CLI formatter acceptance and disposable local fixtures.
$root = dirname( __DIR__, 2 );
require $root . '/tools/vendor/autoload.php';
$directory = $root . '/.cache/formatting-tests';

if ( ! is_dir( $directory ) ) {
	mkdir( $directory, 0700, true );
}

$checks  = [];
$assert  = static function ( bool $value, string $label ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$run     = static function ( array $arguments ) use ( $root ) {
	$pipes       = [];
	$descriptors = [
		0 => [ 'pipe', 'r' ],
		1 => [ 'pipe', 'w' ],
		2 => [ 'pipe', 'w' ],
	];
	$process     = proc_open( array_merge( [ PHP_BINARY ], $arguments ), $descriptors, $pipes, $root );
	fclose( $pipes[0] );
	$output = stream_get_contents( $pipes[1] );
	$error  = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$status = proc_close( $process );
	return [
		'status' => $status,
		'output' => $output,
		'error'  => $error,
	];
};
$sniffs  = 'LogicalFormsCS.Formatting.OwnerSpacing,LogicalFormsCS.Formatting.ArrayExpression,LogicalFormsCS.Formatting.LongCondition,LogicalFormsCS.Formatting.CompactArrayCall,LogicalFormsCS.Formatting.DeclarationSpacing';
$inspect = static function ( string $file ) use ( $run, $root, $sniffs ) {
	$result = $run( [ $root . '/tools/vendor/bin/phpcs', '--standard=' . $root . '/tools/phpcs.xml.dist', '--sniffs=' . $sniffs, '--report=json', $file ] );
	$start  = strpos( $result['output'], '{' );
	$report = json_decode( substr( $result['output'], $start, strrpos( $result['output'], '}' ) - $start + 1 ), true, 512, JSON_THROW_ON_ERROR );
	return $report;
};
$fix     = static fn( string $file ) => $run( [ $root . '/tools/vendor/bin/phpcbf', '--standard=' . $root . '/tools/phpcs.xml.dist', '--sniffs=' . $sniffs, $file ] );
$cases   = [
	'inline-callback'       => '<?php add_action( "init", [ $this, "handle" ] );',
	'conditional-callback'  => '<?php if ( has_action( "init", [ $this, "handle" ] ) ) { return; }',
	'callback-return-array' => '<?php $mapped = array_map( static fn( $item ) => [ "id" => $item, "name" => $item ], $values );',
	'closure-local-array'   => '<?php if ( array_filter( $values, static function ( $value ) { $allowed = [ "one", "two" ]; return in_array( $value, $allowed, true ); } ) ) { return; }',
	'single-nested-option'  => '<?php if ( false === filter_var( $id, FILTER_VALIDATE_INT, [ "options" => [ "min_range" => 1 ] ] ) ) { return; }',
	'nested-callback'       => '<?php $callbacks = array_merge( [ [ $this, "handle" ] ], $others );',
	'map-callback'          => '<?php $mapped = array_map( [ $this, "handle" ], $values );',
	'single-item'           => '<?php if ( in_array( $type, [ "text" ], true ) ) { return; }',
	'empty-array'           => '<?php if ( [] === $fields ) { return; }',
	'skipped-list-item'     => '<?php [ , $term ] = search_context();',
	'foreach-destructuring' => '<?php foreach ( $pairs as [ $name, $id ] ) { save( $name, $id ); }',
	'nested-destructuring'  => '<?php if ( array_filter( [ ( [ $name, $id ] = $pair ) ] ) ) { return; }',
	'named-array'           => "<?php\n\$areas = [\n\t'one',\n\t'two',\n];\n\nforeach ( \$areas as \$area ) {\n\tprocess( \$area );\n}\n",
];

foreach ( $cases as $name => $code ) {
	$file = $directory . '/' . $name . '.php';
	file_put_contents( $file, $code );
	$report = $inspect( $file );
	$assert( 0 === $report['totals']['errors'], 'Allowed: ' . $name );
}

$invalid = [
	'inline-list'     => '<?php if ( in_array( $type, [ "one", "two" ], true ) ) { return; }',
	'foreach-literal' => '<?php foreach ( [ "one", "two" ] as $type ) { work(); }',
	'array-diff'      => '<?php if ( array_diff( $keys, [ "one", "two" ] ) ) { return; }',
	'array-merge'     => '<?php $values = array_merge( $old, [ "one", "two" ] );',
	'map-values'      => '<?php $values = array_map( $callback, [ "one", "two" ] );',
];

foreach ( $invalid as $name => $code ) {
	$file = $directory . '/' . $name . '.php';
	file_put_contents( $file, $code );
	$report   = $inspect( $file );
	$messages = array_merge( ...array_column( $report['files'], 'messages' ) );
	$assert( (bool) array_filter( $messages, static fn( $message ) => str_ends_with( $message['source'], '.ExtractArray' ) ), 'Extraction required: ' . $name );
	$fix( $file );
	$assert( $code === file_get_contents( $file ), 'Unsafe array movement is not an automatic whitespace fix: ' . $name );
}

$fixable = [
	'single-multiline'   => "<?php\nif ( in_array( \$type, [\n\t'text',\n], true ) ) {\n\treturn;\n}\n",
	'callback-multiline' => "<?php\nif ( has_action( 'init', [\n\t\$this,\n\t'handle',\n] ) ) {\n\treturn;\n}\n",
	'medium-if'          => "<?php\nif (\n\t! \$item\n\t|| array_diff(\n\t\tarray_keys( \$patch ),\n\t\t\$allowed_patch_keys\n\t)\n\t|| ( array_key_exists( 'settings', \$patch ) && ! is_array( \$patch['settings'] ) )\n) {\n\treturn;\n}\n",
	'short-two-checks'   => "<?php\nif (\n\tarray_diff(\n\t\tarray_keys( \$settings ),\n\t\t\$allowed_settings_keys\n\t)\n\t|| ! isset( \$settings[ \$key ] )\n) {\n\treturn;\n}\n",
	'short-membership'   => "<?php\nif ( in_array(\n\t\$mode,\n\t\$allowed_modes,\n\ttrue\n) ) {\n\treturn;\n}\n",
	'declaration-group'  => "<?php\n\$seen = [];\n\n\$areas = [ 'one', 'two' ];\n\nforeach ( \$areas as \$area ) {\n\tprocess( \$area );\n}\n",
	'long-executable'    => '<?php $value = null; $seen = []; if ( is_array( $value ) && isset( $value["required"] ) && ( $value["required"] || ($seen[] = "unsafe") ) && count( $value ) > 2 && strlen( "A longer check that verifies this condition actually needs wrapping" ) > 1 && count( $value ) < 1000 ) { $seen[] = "ran"; } echo json_encode($seen);',
	'long-guard'         => '<?php $value = null; $seen = []; if ( is_array( $value ) && isset( $value["required"] ) && ( $value["required"] || ($seen[] = "unsafe") ) && count( $value ) > 2 ) { $seen[] = "ran"; } echo json_encode($seen);',
	'grouped-guards'     => '<?php $a = true; $b = false; $out = 0; if ( ( $a && $b ) || ( strlen( "a deliberately long predicate used only for formatting acceptance" ) > 10 && $a ) || $b ) { $out++; } echo $out;',
	'template-html'      => '<?php $value = null; ?> <main> <?php if ( is_array( $value ) && isset( $value["required"] ) && ( $value["required"] || count( $value ) > 100 ) && count( $value ) < 1000 ) : ?>visible<?php endif; ?> </main>',
];
$parser  = ( new PhpParser\ParserFactory() )->createForHostVersion();
$printer = new PhpParser\PrettyPrinter\Standard();
$allowed_names = [ 'medium-if', 'short-membership', 'short-two-checks' ];

foreach ( $fixable as $name => $code ) {
	$file = $directory . '/' . $name . '.php';
	file_put_contents( $file, $code );
	$old_tree   = $printer->prettyPrint( $parser->parse( $code ) );
	$output_cases = [ 'long-guard', 'long-executable', 'grouped-guards', 'template-html' ];
	$old_output = in_array( $name, $output_cases, true ) ? $run( [ $file ] ) : null;
	$fix( $file );
	$fixed  = file_get_contents( $file );
	$report = $inspect( $file );
	$assert( 0 === $report['totals']['errors'], 'Fix reaches the selected standard: ' . $name );

	if ( in_array( $name, $allowed_names, true ) ) {
		$assert( ! str_contains( substr( $fixed, strpos( $fixed, 'if (' ), strpos( $fixed, '{' ) - strpos( $fixed, 'if (' ) ), "\n" ), 'Readable checks keep their calls and condition inline: ' . $name );
	}

	$assert( $printer->prettyPrint( $parser->parse( $fixed ) ) === $old_tree, 'Fix preserves expression grouping and all executable syntax: ' . $name );
	$fix( $file );
	$assert( $fixed === file_get_contents( $file ), 'Second formatting pass is byte-stable: ' . $name );

	if ( null !== $old_output ) {
		$assert( $run( [ $file ] ) === $old_output, 'Actual output, errors and short-circuit behavior are unchanged: ' . $name );
	}
}

$files = glob( $directory . '/*.php' );

foreach ( $files as $file ) {
	unlink( $file );
}

rmdir( $directory );
$artifact_directory = $root . '/artifacts/coding-style';

if ( ! is_dir( $artifact_directory ) ) {
	mkdir( $artifact_directory, 0700, true );
}

file_put_contents(
	$artifact_directory . '/formatter-tests.json',
	json_encode(
		[
			'passed' => count( $checks ),
			'checks' => $checks,
		],
		JSON_PRETTY_PRINT
	)
);
echo count( $checks ) . " formatter assertions passed.\n";
