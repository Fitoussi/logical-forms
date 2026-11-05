<?php
/**
 * Track only pages owned by the local Embed acceptance run.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$ledger = LFORMS_PATH . '.cache/entries-admin-fixtures.json';
$fixture = json_decode( file_get_contents( $ledger ), true );
$mode = getenv( 'LFORMS_EMBED_QA_MODE' );

if ( 'setup' === $mode && ! isset( $fixture['embed'] ) ) {
	$marker = 'Logical Forms Embed QA ' . wp_generate_uuid4();
	$content = '<!-- wp:paragraph --><p>Existing page content.</p><!-- /wp:paragraph -->';
	$classic_content = 'Existing classic page content.';
	$fixture['embed'] = [
		'marker'         => $marker,
		'content'        => $content,
		'page'           => 0,
		'classicContent' => $classic_content,
		'classicPage'    => 0,
	];
	file_put_contents( $ledger, wp_json_encode( $fixture ) );
	wp_set_current_user( $fixture['users']['administrator'] );
	$page = [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $marker . ' existing',
		'post_content' => $content,
	];
	$id = wp_insert_post( wp_slash( $page ), true );

	if ( is_wp_error( $id ) || ! $id ) {
		throw new RuntimeException( 'Could not create the disposable published page.' );
	}

	$fixture['embed']['page'] = $id;
	$page['post_title']      = $marker . ' classic';
	$page['post_content']    = $classic_content;
	$classic_id              = wp_insert_post( wp_slash( $page ), true );

	if ( is_wp_error( $classic_id ) || ! $classic_id ) {
		throw new RuntimeException( 'Could not create the disposable Classic Editor page.' );
	}

	$fixture['embed']['classicPage'] = $classic_id;
	update_post_meta( $classic_id, 'classic-editor-remember', 'classic-editor' );
	file_put_contents( $ledger, wp_json_encode( $fixture ) );
	echo "Embed fixture ready.\n";
} elseif ( 'cleanup' === $mode && isset( $fixture['embed'] ) ) {
	$owner = $fixture['users']['administrator'];
	$statuses = [ 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft' ];
	$pages = get_posts(
		[
			'post_type'      => 'page',
			'post_status'    => $statuses,
			'author'         => $owner,
			'posts_per_page' => -1,
		]
	);

	foreach ( $pages as $page ) {
		if ( str_starts_with( $page->post_title, $fixture['embed']['marker'] . ' ' ) ) {
			wp_delete_post( $page->ID, true );
		}
	}

	unset( $fixture['embed'] );
	file_put_contents( $ledger, wp_json_encode( $fixture ) );
	echo "Embed-owned pages removed.\n";
}
