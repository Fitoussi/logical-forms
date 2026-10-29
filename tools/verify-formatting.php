<?php
/**
 * Compare owned PHP syntax trees after reviewed array extraction and formatting.
 *
 * @package LogicalForms\Tools
 */

if ( 'cli' !== PHP_SAPI || count( $argv ) !== 3 ) {
	exit( "Usage: php tools/verify-formatting.php <before-directory> <extractions.json>\n" );
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- Standalone CLI acceptance diagnostics and private files.
require __DIR__ . '/vendor/autoload.php';

$parser        = ( new PhpParser\ParserFactory() )->createForHostVersion();
$before        = rtrim( $argv[1], '/' );
$extractions   = json_decode( file_get_contents( $argv[2] ), true, 512, JSON_THROW_ON_ERROR );
$substitutions = [];

foreach ( $extractions as $extraction ) {
	$array = $parser->parse( '<?php return ' . $extraction['array'] . ';' )[0]->expr;
	$substitutions[ $extraction['file'] ][ $extraction['variable'] ] = $array;
}

/**
 * Ignore positions/comments and inline only explicitly recorded temporary arrays.
 *
 * @param mixed $value Current syntax value.
 * @param array $arrays Recorded extraction map for one file.
 * @param bool  $after Whether this is the revised source.
 *
 * @return mixed Canonical syntax tree.
 */
function lforms_style_tree( $value, array $arrays, bool $after ) {
	if (
		$value instanceof PhpParser\Node\Stmt\Expression
		&& $value->expr instanceof PhpParser\Node\Expr\Assign
		&& $value->expr->var instanceof PhpParser\Node\Expr\Variable
		&& isset( $arrays[ $value->expr->var->name ] )
		&& $after
	) {
		$name = $value->expr->var->name;
		$actual = lforms_style_tree( $value->expr->expr, $arrays, true );
		$expected = lforms_style_tree( $arrays[ $name ], [], false );

		if ( $actual !== $expected ) {
			throw new RuntimeException( 'An extracted array initializer changed: ' . $name );
		}

		return '__lforms_extracted_declaration__';
	}

	if ( $value instanceof PhpParser\Node\Expr\Variable && is_string( $value->name ) && isset( $arrays[ $value->name ] ) && $after ) {
		return lforms_style_tree( $arrays[ $value->name ], [], false );
	}

	if ( $value instanceof PhpParser\Node ) {
		$tree = [
			'node' => $value->getType(),
		];

		foreach ( $value->getSubNodeNames() as $name ) {
			$tree[ $name ] = lforms_style_tree( $value->$name, $arrays, $after );
		}

		return $tree;
	}

	if ( is_array( $value ) ) {
		$result = [];

		foreach ( $value as $item ) {
			$item = lforms_style_tree( $item, $arrays, $after );

			if ( '__lforms_extracted_declaration__' !== $item ) {
				$result[] = $item;
			}
		}

		return $result;
	}

	return $value;
}

$checked  = [];
$failures = [];
$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $before, FilesystemIterator::SKIP_DOTS ) );

foreach ( $iterator as $file ) {
	if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
		continue;
	}

	$relative = substr( $file->getPathname(), strlen( $before ) + 1 );

	if ( str_starts_with( $relative, 'tools/Standards/' ) ) {
		continue;
	}

	$new_nodes = $parser->parse( file_get_contents( $relative ) );
	$finder = new PhpParser\NodeFinder();
	$assignments = $finder->findInstanceOf( $new_nodes, PhpParser\Node\Expr\Assign::class );

	foreach ( $substitutions[ $relative ] ?? [] as $name => $array ) {
		$declarations = array_filter( $assignments, static fn( $assignment ) => $assignment->var instanceof PhpParser\Node\Expr\Variable && $name === $assignment->var->name );

		if ( 1 !== count( $declarations ) ) {
			throw new RuntimeException( 'Expected one extracted array declaration: ' . $relative . ' ' . $name );
		}
	}

	$old       = lforms_style_tree( $parser->parse( file_get_contents( $file->getPathname() ) ), [], false );
	$new       = lforms_style_tree( $parser->parse( file_get_contents( $relative ) ), $substitutions[ $relative ] ?? [], true );
	$checked[] = $relative;

	if ( $old !== $new ) {
		$failures[] = $relative;
		file_put_contents( 'artifacts/coding-style/' . str_replace( '/', '-', $relative ) . '.ast-before.json', json_encode( $old, JSON_PRETTY_PRINT ) );
		file_put_contents( 'artifacts/coding-style/' . str_replace( '/', '-', $relative ) . '.ast-after.json', json_encode( $new, JSON_PRETTY_PRINT ) );
	}
}

$report = [
	'checked'  => count( $checked ),
	'files'    => $checked,
	'failures' => $failures,
];
file_put_contents( 'artifacts/coding-style/ast-comparison.json', json_encode( $report, JSON_PRETTY_PRINT ) );
echo json_encode(
	[
		'checked'  => count( $checked ),
		'failures' => $failures,
	]
) . PHP_EOL;
exit( $failures ? 1 : 0 );
