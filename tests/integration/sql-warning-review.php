<?php
/**
 * Native database regression coverage for the nine reviewed SQL warnings.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Loader;
use LogicalForms\Privacy\Contributors;
use LogicalForms\Retention\Policy;
use LogicalForms\Retention\Runner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if (
	! defined( 'WP_CLI' )
	|| ! WP_CLI
	|| 'lf_sql_review_20261201' !== DB_NAME
	|| realpath( ABSPATH ) !== realpath( getenv( 'LFORMS_SQL_REVIEW_SITE' ) ?: '' )
	|| '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST )
	|| ! current_user_can( 'manage_options' )
) {
	exit( 'Use only the owned SQL-review loopback database as an administrator.' );
}

/**
 * Exercise actual prepared queries and verify unrelated records remain unchanged.
 */
final class LogicalFormsSqlWarningReview {

	/**
	 * Successful checks without personal fixture data.
	 *
	 * @var array
	 */
	private static array $checks = [];

	/**
	 * Forms owned by this fixture.
	 *
	 * @var array
	 */
	private static array $forms = [];

	/**
	 * Require a native result or expose its error during the test.
	 *
	 * @param mixed $result Native result.
	 *
	 * @throws RuntimeException When a native operation fails.
	 * @return mixed Successful result.
	 */
	private static function ok( $result ) {
		if ( is_wp_error( $result ) ) {
			throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
		}

		return $result;
	}

	/**
	 * Record an assertion.
	 *
	 * @param bool   $condition Expected outcome.
	 * @param string $label Nonsecret description.
	 *
	 * @throws RuntimeException When the assertion fails.
	 * @return void
	 */
	private static function check( bool $condition, string $label ): void {
		if ( ! $condition ) {
			throw new RuntimeException( $label );
		}

		self::$checks[] = $label;
	}

	/**
	 * Create a text form with notifications disabled and an explicit retention mode.
	 *
	 * @param string $mode Retention mode.
	 *
	 * @return array Saved form.
	 */
	private static function form( string $mode = 'keep' ): array {
		$form = self::ok( API::create_form( [ 'title' => 'SQL review ' . wp_generate_uuid4() ] ) );
		self::$forms[] = $form['id'];
		$form = self::ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) )['form'];
		$definition = $form['definition'];
		$definition['actions']['items'][2]['enabled'] = false;
		$definition['settings']['privacy'] = [
			'retention'      => $mode,
			'retention_days' => 30,
		];
		return self::ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	}

	/**
	 * Create a native entry without replaying submission actions.
	 *
	 * @param array  $form Saved form.
	 * @param string $value Text value.
	 *
	 * @return array Saved entry.
	 */
	private static function entry( array $form, string $value ): array {
		return self::ok( API::create_entry( $form['id'], [ 1 => $value ], $form['version'] ) );
	}

	/**
	 * Query a literal text condition through the protected public API.
	 *
	 * @param array  $form Owning form.
	 * @param string $value Text operand.
	 * @param string $compare Allowed comparison.
	 *
	 * @return array Native results.
	 */
	private static function match( array $form, string $value, string $compare = '=' ): array {
		$args = [
			'form_id'     => $form['id'],
			'field_query' => [
				'clauses' => [
					[
						'field'   => 1,
						'compare' => $compare,
						'value'   => $value,
					],
				],
			],
		];
		return self::ok( API::query_entries( $args ) );
	}

	/**
	 * Seed an inert run with a unique intent key for ownership checks.
	 *
	 * @param array $form Saved form.
	 * @param array $entry Saved entry.
	 * @param int   $action Action identity.
	 *
	 * @return array Native run.
	 */
	private static function run_record( array $form, array $entry, int $action ): array {
		return self::ok(
			RunStorage::insert(
				[
					'id'   => $action,
					'type' => 'email',
				],
				$entry,
				$form,
				[ 'message' => 'Inert SQL review fixture' ],
				'queued',
				'',
				[
					'reason' => 'submission',
					'key'    => wp_generate_uuid4(),
				],
				1
			)
		);
	}

	/**
	 * Exercise the internal cancellation helper in its required transaction.
	 *
	 * @param string $column Ownership column.
	 * @param int    $id Owner identity.
	 * @param bool   $erase Whether to delete owned records.
	 * @param array  $actions Selected action IDs.
	 *
	 * @return void
	 */
	private static function cancel( string $column, int $id, bool $erase = false, array $actions = [] ): void {
		self::ok( Transaction::begin() );

		try {
			self::ok( RunStorage::cancel_owned( $column, $id, $erase, $actions ) );
			self::check( Transaction::commit(), 'Owned cancellation transaction commits' );
		} catch ( Throwable $failure ) {
			Transaction::rollback();
			throw $failure;
		}
	}

	/**
	 * Run all nine flagged call sites against the disposable native database.
	 *
	 * @return void
	 */
	public static function execute(): void {
		global $wpdb;
		$admin = get_current_user_id();
		$privacy_table = $wpdb->prefix . 'lforms_helpscout_results';
		$created_privacy_table = false;

		try {
			$first = self::form();
			$other = self::form();
			$attack = "x' OR 1=1 -- ";
			$literal = self::entry( $first, $attack );
			$wildcard = self::entry( $first, '100%_literal' );
			self::entry( $first, '100ABliteral' );
			$foreign = self::entry( $other, $attack );
			$result = self::match( $first, $attack );
			self::check( 1 === $result['total'] && $literal['id'] === $result['items'][0]['id'], 'Quoted SQL-like text matches only its literal entry within the selected form' );
			$result = self::match( $first, '%_', 'contains' );
			self::check( 1 === $result['total'] && $wildcard['id'] === $result['items'][0]['id'], 'LIKE percent and underscore are literal filter text, not injected wildcard matches' );
			$result = self::match( $first, '100%_', 'starts_with' );
			self::check( 1 === $result['total'], 'Prefix filtering escapes wildcard operands' );
			$result = self::ok( API::query_entries( [ 'form_id' => $first['id'] ] ) );
			self::check( 3 === $result['total'] && ! isset( $result['items'][0]['field_values'] ), 'Summary column list and count stay bounded to the selected form' );
			$result = self::ok(
				API::query_entries(
					[
						'form_id' => $first['id'],
						'include' => 'full',
						'orderby' => 'id',
						'order'   => 'ASC',
					]
				)
			);
			self::check( $literal['id'] === $result['items'][0]['id'] && isset( $result['items'][0]['field_values'] ), 'Full projection adds only the fixed payload column and preserves ordering' );
			$invalid_queries = [
				[ 'form_id' => '1 OR 1=1' ],
				[ 'user_id' => '0 OR 1=1' ],
				[ 'id_after' => '0 OR 1=1' ],
				[ 'orderby' => 'id DESC; DROP TABLE entries' ],
				[ 'order' => 'DESC LIMIT 999' ],
				[ 'status' => "accepted' OR 1=1 --" ],
				[ 'origin' => "api' OR 1=1 --" ],
				[ 'created_after' => "2026-01-01' OR 1=1" ],
				[ 'include' => 'full,secret' ],
				[ 'per_page' => '1 UNION SELECT 1' ],
			];

			foreach ( $invalid_queries as $index => $args ) {
				self::check( is_wp_error( API::query_entries( $args ) ), 'Invalid entry query identifier/operator/value is rejected: ' . $index );
			}

			$invalid_clauses = [
				[ 'field' => '1 OR 1=1' ],
				[ 'compare' => "= 'x' OR 1=1 --" ],
				[ 'component' => "x' OR 1=1" ],
				[ 'ordinal' => '0 OR 1=1' ],
				[ 'type' => 'text UNION SELECT' ],
			];
			$base_clause = [
				'field' => 1,
				'value' => $attack,
			];

			foreach ( $invalid_clauses as $index => $patch ) {
				$args = [
					'form_id'     => $first['id'],
					'field_query' => [ 'clauses' => [ array_replace( $base_clause, $patch ) ] ],
				];
				self::check( is_wp_error( API::query_entries( $args ) ), 'Invalid field-filter identifier/operator is rejected: ' . $index );
			}

			$args = [
				'form_id'     => $first['id'],
				'field_query' => [
					'relation' => 'OR 1=1 --',
					'clauses'  => [ $base_clause ],
				],
			];
			self::check( is_wp_error( API::query_entries( $args ) ), 'Field-filter relation cannot inject SQL syntax' );
			$existing = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $privacy_table ) ) );
			self::check( null === $existing, 'Disposable site has no pre-existing inactive-owner fixture table' );
			$created_privacy_table = false !== $wpdb->query( $wpdb->prepare( 'CREATE TABLE %i (form_id bigint unsigned NOT NULL, entry_id bigint unsigned NOT NULL)', $privacy_table ) );
			self::check( $created_privacy_table, 'Create only the owned inactive-contributor fixture table' );
			$wpdb->insert(
				$privacy_table,
				[
					'form_id'  => $first['id'],
					'entry_id' => $literal['id'],
				]
			);
			self::check( 1 === count( Contributors::unavailable( $literal ) ), 'Exact form/entry detects its retained inactive-owner data' );
			self::check( [] === Contributors::unavailable( $foreign ), 'Unrelated entry does not inherit another entry privacy warning' );
			$wrong_owner = $literal;
			$wrong_owner['form_id'] = $other['id'];
			self::check( [] === Contributors::unavailable( $wrong_owner ), 'Privacy lookup requires both form and entry identity' );
			self::check( 1 === count( Contributors::unavailable() ), 'Site-wide privacy lookup handles the empty optional WHERE branch' );
			self::check( [] === Contributors::unavailable( [
				'form_id' => '0 OR 1=1',
				'id'      => '0 OR 1=1'
			] ), 'Privacy numeric operands cannot broaden ownership with SQL-like text' );
			$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $privacy_table ) );
			$created_privacy_table = false;
			$run_a = self::run_record( $first, $literal, 901 );
			$run_b = self::run_record( $first, $wildcard, 902 );
			$run_c = self::run_record( $other, $foreign, 901 );
			$result = self::ok( Loader::runs()->query( [ 'form_id' => $first['id'] ] ) );
			self::check( 2 === $result['total'] && 2 === count( $result['items'] ), 'Action history COUNT and SELECT use the same form restriction' );
			$result = self::ok( Loader::runs()->query( [
				'entry_id' => $literal['id'],
				'status'   => 'queued',
				'order_by' => 'updated_at'
			] ) );
			self::check( 1 === $result['total'] && $run_a['id'] === $result['items'][0]['id'], 'Action history combines prepared entry/status filters and fixed alternate ordering' );
			self::check( 3 === self::ok( Loader::runs()->query() )['total'], 'Action history empty optional filters use the fixed base condition' );
			$invalid_runs = [
				[ 'form_id' => '1 OR 1=1' ],
				[ 'entry_id' => '1 OR 1=1' ],
				[ 'status' => "queued' OR 1=1 --" ],
				[ 'order_by' => 'id; DELETE FROM runs' ],
				[ 'per_page' => '100 UNION SELECT' ],
			];

			foreach ( $invalid_runs as $index => $args ) {
				self::check( is_wp_error( Loader::runs()->query( $args ) ), 'Invalid action-history input is rejected: ' . $index );
			}

			self::check( is_wp_error( RunStorage::cancel_owned( 'entry_id OR 1=1', $literal['id'] ) ), 'Internal cancellation rejects an unapproved ownership column' );
			self::cancel( 'form_id', $first['id'], false, [ '901) OR 1=1 --' ] );
			self::check( 'canceled' === self::ok( RunStorage::get( $run_a['id'] ) )['status'], 'Cancellation casts selected action IDs to integer operands' );
			self::check( 'queued' === self::ok( RunStorage::get( $run_b['id'] ) )['status'], 'Cancellation leaves a different action in the same form untouched' );
			self::check( 'queued' === self::ok( RunStorage::get( $run_c['id'] ) )['status'], 'Cancellation leaves the same action in another form untouched' );
			self::cancel( 'entry_id', $literal['id'], true );
			self::check( is_wp_error( RunStorage::get( $run_a['id'] ) ), 'Permanent run deletion selects the intended entry only' );
			self::check( ! is_wp_error( RunStorage::get( $run_b['id'] ) ) && ! is_wp_error( RunStorage::get( $run_c['id'] ) ), 'Permanent deletion preserves unrelated same-form and foreign-form runs' );
			self::cancel( 'form_id', $first['id'] );
			self::check( 'canceled' === self::ok( RunStorage::get( $run_b['id'] ) )['status'] && 'queued' === self::ok( RunStorage::get( $run_c['id'] ) )['status'], 'Empty action selection cancels only the selected form' );
			$trash_form = self::form( 'trash' );
			$delete_form = self::form( 'delete' );
			$trash_old = self::entry( $trash_form, 'Old trash candidate' );
			$trash_existing = self::entry( $trash_form, 'Already trashed' );
			$trash_young = self::entry( $trash_form, 'Young trash candidate' );
			$delete_old = self::entry( $delete_form, 'Old deletion candidate' );
			$old = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
			$aged_entries = [
				$trash_old,
				$trash_existing,
				$delete_old,
			];

			foreach ( $aged_entries as $entry ) {
				$wpdb->update( Installer::entries_table(), [ 'created_at' => $old ], [ 'id' => $entry['id'] ] );
			}

			$wpdb->update(
				Installer::entries_table(),
				[
					'status'            => 'trash',
					'retention_trashed' => 1,
				],
				[ 'id' => $trash_existing['id'] ]
			);
			self::check( 1 === self::ok( Policy::preview( $trash_form ) )['count'], 'Trash preview fixed clause excludes young and already-trashed entries' );
			self::check( 1 === self::ok( Policy::preview( $delete_form ) )['count'], 'Delete preview empty optional clause preserves form and cutoff restrictions' );
			delete_option( 'lforms_retention_progress' );
			self::ok( Runner::tick() );
			self::check( 'trash' === self::ok( API::get_entry( $trash_old['id'] ) )['status'], 'Retention runner fixed trash clause selects its aged entry' );
			self::check( 'accepted' === self::ok( API::get_entry( $trash_young['id'] ) )['status'], 'Retention runner preserves a young entry in the same form' );
			self::check( is_wp_error( API::get_entry( $delete_old['id'] ) ), 'Retention runner empty optional clause deletes its aged candidate' );
			self::check( ! is_wp_error( API::get_entry( $foreign['id'] ) ), 'Retention runner preserves entries in keep-indefinitely forms' );
			wp_set_current_user( 0 );
			self::check( is_wp_error( API::query_entries() ), 'Unauthenticated callers cannot enter the management entry query' );
			self::check( is_wp_error( Loader::runs()->query() ), 'Unauthenticated callers cannot query action history' );
			self::check( is_wp_error( Policy::preview( $trash_form ) ) && is_wp_error( Runner::tick() ), 'Unauthenticated CLI callers cannot preview or run retention' );
			wp_set_current_user( $admin );
			self::check( '' === $wpdb->last_error, 'Native query paths complete without a database error' );
		} finally {
			wp_set_current_user( $admin );

			if ( $created_privacy_table ) {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $privacy_table ) );
			}

			foreach ( self::$forms as $id ) {
				$form = API::get_form( $id );

				if ( ! is_wp_error( $form ) ) {
					$form = self::ok( API::update_form( $id, [ 'status' => 'trash' ], $form['version'] ) );
					$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) );
					self::ok( Loader::forms()->delete_trashed( $id, $form['version'], $count ) );
				}
			}
		}

		WP_CLI::line( wp_json_encode( [ 'checks' => self::$checks ], JSON_PRETTY_PRINT ) );
	}
}

LogicalFormsSqlWarningReview::execute();
