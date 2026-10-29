<?php
/**
 * Temporary local-only acceptance capture; installed and removed by the fixture harness.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery -- Disposable local QA boundary and private evidence.
$qa_root = WP_PLUGIN_DIR . '/logical-forms/';
$qa_path = $qa_root . '.cache/immediate-worker-fixtures.json';
$qa_read = static fn() => is_file( $qa_path ) ? json_decode( file_get_contents( $qa_path ), true ) : null;
$qa_data = $qa_read();

if ( ! is_array( $qa_data ) || $qa_data['expires'] < time() || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	return;
}

if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}

$qa_control = static function () use ( $qa_root ) {
	$file = $qa_root . '.cache/immediate-worker-control.json';
	return is_file( $file ) ? json_decode( file_get_contents( $file ), true ) : [];
};
$qa_owned   = static function ( array $ids ) use ( $qa_read ): bool {
	global $wpdb;
	$fixture = $qa_read();

	foreach ( $ids as $id ) {
		$form_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT form_id FROM {$wpdb->prefix}logical_forms_action_runs WHERE id=%d", $id ) );

		if ( ! in_array( $form_id, $fixture['forms'], true ) ) {
			return false;
		}
	}

	return (bool) $ids;
};
add_filter(
	'logical_forms_action_background_request',
	static function ( $allowed, $ids ) use ( $qa_control, $qa_owned ) {
		return $qa_owned( $ids ) && 'defer' === ( $qa_control()['dispatch'] ?? '' ) ? false : $allowed;
	},
	10,
	2
);
add_filter(
	'pre_http_request',
	static function ( $result, $args, $url ) use ( $qa_owned, $qa_control, $qa_root ) {
		$body = is_string( $args['body'] ?? null ) ? json_decode( $args['body'], true ) : null;

		if ( ! str_contains( rawurldecode( $url ), '/logical-forms/v1/actions/worker' ) || ! is_array( $body ) || ! is_string( $body['ticket'] ?? null ) ) {
			return $result;
		}

		$ticket = $body['ticket'];
		$raw    = get_option( 'lforms_worker_ticket_' . hash( 'sha256', $ticket ), '' );
		$data   = json_decode( $raw, true );

		if ( ! $data || ! $qa_owned( $data['ids'] ) ) {
			return $result;
		}

		file_put_contents(
			$qa_root . '.cache/immediate-worker-requests.jsonl',
			wp_json_encode(
				[
					'ticket'        => $ticket,
					'ids'           => $data['ids'],
					'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
					'blocking'      => $args['blocking'],
					'cookies'       => $args['cookies'],
					'body_keys'     => array_keys( $body ),
				]
			) . "\n",
			FILE_APPEND | LOCK_EX
		);
		$mode = $qa_control()['dispatch'] ?? '';

		if ( 'error' === $mode ) {
			return new WP_Error( 'qa_loopback_blocked' );
		}

		if ( 'hold' === $mode ) {
			return [
				'headers'  => [],
				'body'     => '',
				'response' => [
					'code'    => 200,
					'message' => 'QA held',
				],
			];
		}

		return $result;
	},
	1,
	3
);
add_filter(
	'pre_wp_mail',
	static function ( $result, $mail ) use ( $qa_owned, $qa_control, $qa_root ) {
		$headers = is_array( $mail['headers'] ) ? implode( "\n", $mail['headers'] ) : $mail['headers'];

		if ( ! preg_match( '/X-Logical-Forms-Run:\s*([0-9]+)/', $headers, $match ) || ! $qa_owned( [ (int) $match[1] ] ) ) {
			return $result;
		}

		file_put_contents(
			$qa_root . '.cache/immediate-worker-mail.jsonl',
			wp_json_encode(
				[
					'run'           => (int) $match[1],
					'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
					'ajax'          => wp_doing_ajax(),
					'rest'          => defined( 'REST_REQUEST' ) && REST_REQUEST,
					'admin'         => is_admin(),
					'cron'          => wp_doing_cron(),
					'cli'           => defined( 'WP_CLI' ) && WP_CLI,
				]
			) . "\n",
			FILE_APPEND | LOCK_EX
		);

		if ( 'exception' === ( $qa_control()['mail'] ?? '' ) ) {
			throw new RuntimeException( 'QA uncertain outcome' );
		}

		return 'fail' !== ( $qa_control()['mail'] ?? '' );
	},
	-PHP_INT_MAX,
	2
);
add_action(
	'logical_forms_email_delivery_updated',
	static function ( $settings ) use ( $qa_read, $qa_path ) {
		$fixture = $qa_read();
        $cookie = wp_parse_auth_cookie();

		if ( ( defined( 'WP_CLI' ) && WP_CLI && '1' === getenv( 'LFORMS_WORKER_QA' ) ) || ( $cookie['token'] ?? wp_get_session_token() ) === $fixture['token'] ) {
			$fixture['last_delivery'] = $settings;
			file_put_contents( $qa_path, wp_json_encode( $fixture ) );
		}
	}
);

add_filter(
	'rest_authentication_errors',
	static function ( $result ) use ( $qa_owned, $qa_control ) {
		if ( ! ( $qa_control()['rest_block'] ?? false ) ) {
			return $result;
		}

		$input  = json_decode( file_get_contents( 'php://input' ), true );
		$ticket = $input['ticket'] ?? null;
		$data   = is_string( $ticket ) ? json_decode( get_option( 'lforms_worker_ticket_' . hash( 'sha256', $ticket ), '' ), true ) : null;

		if ( is_array( $data ) && $qa_owned( $data['ids'] ) ) {
			return new WP_Error(
				'qa_rest_blocked',
				'QA REST access restriction',
				[
					'status' => 403,
				]
			);
		}

		return $result;
	}
);
