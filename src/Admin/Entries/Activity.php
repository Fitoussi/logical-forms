<?php
/**
 * Entry activity timeline and deletion command.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\Entries\Activity as EntryActivity;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Present saved activity for an entry.
 */
final class Activity {

	/**
	 * Show the requested page of entry activity.
	 *
	 * @param array $entry Authorized entry.
	 * @param array $form Owning form.
	 * @param array $context Entry screen context.
	 * @return void
	 */
	public static function render( array $entry, array $form, array $context ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Screen::integer validates a page of authorized activity.
		$page   = Screen::integer( wp_unslash( $_GET['activity_page'] ?? '' ) ) ?? 1;
		$result = EntryActivity::for_entry( $entry['id'], $form['id'], $page );

		if ( is_wp_error( $result ) ) {
			echo '<p class="logical-forms-entry-muted">' . esc_html__( 'Entry activity is unavailable.', 'logical-forms' ) . '</p>';
			return;
		}

		if ( ! $result['rows'] ) {
			echo '<p class="logical-forms-entry-muted">' . esc_html__( 'No activity yet.', 'logical-forms' ) . '</p>';
			return;
		}

		$state = $context['list'];
		$page  = $result['page'];
		echo '<ol class="logical-forms-entry-activity">';

		foreach ( $result['rows'] as $row ) {
			self::render_row( $row, $entry, $state, $page );
		}

		echo '</ol>';

		if ( $page > 1 || $result['older'] ) {
			echo '<nav class="logical-forms-entry-activity-navigation" aria-label="' . esc_attr__( 'Activity navigation', 'logical-forms' ) . '">';

			if ( $page > 1 ) {
				echo '<a class="button" href="' . esc_url( self::url( $state, $entry['id'], $page - 1 ) ) . '">' . esc_html__( 'Show newer', 'logical-forms' ) . '</a>';
			}

			if ( $result['older'] ) {
				echo '<a class="button" href="' . esc_url( self::url( $state, $entry['id'], $page + 1 ) ) . '">' . esc_html__( 'Show more', 'logical-forms' ) . '</a>';
			}

			echo '</nav>';
		}
	}

	/**
	 * Display an event with its date and individual deletion control.
	 *
	 * @param array $row Stored event.
	 * @param array $entry Authorized entry.
	 * @param array $state List context.
	 * @param int   $page Current activity page.
	 * @return void
	 */
	private static function render_row( array $row, array $entry, array $state, int $page ): void {
		$event    = json_decode( $row['data'], true, 8 );
		$kind     = $row['kind'];
		$title    = $event['title'] ?? '';
		$status   = $event['status'] ?? '';
		$detail   = $event['detail'] ?? '';
		$url      = esc_url( $event['url'] ?? '', [ 'http', 'https' ] );
		$datetime = str_replace( ' ', 'T', $row['created_at'] ) . 'Z';

		if ( 'api' === $kind ) {
			$title = __( 'Entry created via API', 'logical-forms' );
		} elseif ( 'submission' === $kind ) {
			$title = __( 'Entry submitted', 'logical-forms' );
		} elseif ( 'edited' === $kind ) {
			$title = __( 'Entry edited', 'logical-forms' );
			$actor = empty( $event['user_id'] ) ? false : get_userdata( (int) $event['user_id'] );

			if ( $actor ) {
				$detail = $actor->display_name;
			}
		} elseif ( 'notification' === $kind ) {
			$title  = '' === $title ? __( 'Notification', 'logical-forms' ) : $title;
			$detail = '' === $detail ? ActionRuns::status_label( $status ) : $detail;
		} else {
			$title  = '' === $title ? __( 'Action', 'logical-forms' ) : $title;
			$detail = '' === $detail ? self::action_status( $status ) : $detail;
		}

		echo '<li><div><strong>' . esc_html( $title ) . '</strong>';

		if ( '' !== $detail && '' !== $url ) {
			/* translators: %s: linked activity detail. */
			$label = sprintf( __( '%s (opens in a new tab)', 'logical-forms' ), $detail );
			echo '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $label ) . '">' . esc_html( $detail ) . ' ' . Icons::render( Icons::EXTERNAL_LINK ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URL and icon markup are escaped above and by Icons.
		} elseif ( '' !== $detail ) {
			echo '<span>' . esc_html( $detail ) . '</span>';
		}

		echo '</div><div class="logical-forms-entry-activity-meta"><time datetime="' . esc_attr( $datetime ) . '">' . esc_html( Display::date( $row['created_at'] ) ) . '</time>';
		self::delete_form( $entry, (int) $row['id'], $state, $page, $title );
		echo '</div></li>';
	}

	/**
	 * Describe an action outcome outside email notifications.
	 *
	 * @param string $status Saved run status.
	 * @return string Translated status.
	 */
	private static function action_status( string $status ): string {
		if ( 'sent' === $status ) {
			return __( 'Completed', 'logical-forms' );
		}

		if ( 'unknown' === $status ) {
			return __( 'Outcome unknown', 'logical-forms' );
		}

		return '' === $status ? '' : ActionRuns::status_label( $status );
	}

	/**
	 * Render an event-specific deletion form.
	 *
	 * @param array  $entry Authorized entry.
	 * @param int    $event_id Activity event ID.
	 * @param array  $state List context.
	 * @param int    $page Activity page.
	 * @param string $title Event title.
	 * @return void
	 */
	private static function delete_form( array $entry, int $event_id, array $state, int $page, string $title ): void {
		$fields = [
			'action'        => 'lforms_entry_activity_delete',
			'entry_id'      => $entry['id'],
			'form_id'       => $entry['form_id'],
			'event_id'      => $event_id,
			'activity_page' => $page,
			'list_state'    => wp_json_encode( $state ),
		];
		/* translators: %s: name of an entry activity event. */
		$label = sprintf( __( 'Delete activity: %s', 'logical-forms' ), $title );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}

		$nonce = wp_create_nonce( 'lforms_entry_activity_delete_' . $entry['id'] . '_' . $entry['form_id'] . '_' . $event_id );
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '">';
		echo '<button class="button-link button-link-delete" type="submit" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Delete event', 'logical-forms' ) . '</button></form>';
	}

	/**
	 * Authorize deletion and return to the activity card.
	 *
	 * @return void
	 */
	public static function handle_delete(): void {
		$keys   = [
			'entry_id',
			'form_id',
			'event_id',
			'_wpnonce',
			'list_state',
			'activity_page',
		];
		$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is verified below against all three IDs.
		$input    = wp_unslash( array_intersect_key( $_POST, array_flip( $keys ) ) );
		$entry_id = Screen::integer( $input['entry_id'] ?? '' );
		$form_id  = Screen::integer( $input['form_id'] ?? '' );
		$event_id = Screen::integer( $input['event_id'] ?? '' );
		$nonce    = is_string( $input['_wpnonce'] ?? null ) ? sanitize_text_field( $input['_wpnonce'] ) : '';

		if (
			'POST' !== $method
			|| ! current_user_can( 'manage_options' )
			|| ! $entry_id
			|| ! $form_id
			|| ! $event_id
			|| ! wp_verify_nonce( $nonce, 'lforms_entry_activity_delete_' . $entry_id . '_' . $form_id . '_' . $event_id )
		) {
			wp_die( esc_html__( 'This activity request could not be verified.', 'logical-forms' ), '', [ 'response' => 403 ] );
		}

		$serialized = $input['list_state'] ?? '';
		$decoded    = is_string( $serialized ) && strlen( $serialized ) <= 4096 ? json_decode( $serialized, true, 8 ) : null;
		$state      = is_array( $decoded ) ? Screen::state( $decoded ) : Screen::invalid();
		$page       = Screen::integer( $input['activity_page'] ?? '' ) ?? 1;

		if ( is_wp_error( $state ) || ( $state['form_id'] && $state['form_id'] !== $form_id ) ) {
			wp_die( esc_html__( 'This entry context is invalid.', 'logical-forms' ), '', [ 'response' => 400 ] );
		}

		$result = EntryActivity::delete( $entry_id, $form_id, $event_id );

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', [ 'response' => (int) ( $result->get_error_data()['status'] ?? 400 ) ] );
		}

		wp_safe_redirect( self::url( $state, $entry_id, $page ), 303 );
		exit;
	}

	/**
	 * Build an entry URL for a specific activity page.
	 *
	 * @param array $state List context.
	 * @param int   $entry_id Entry ID.
	 * @param int   $page Activity page.
	 * @return string Entry activity URL.
	 */
	private static function url( array $state, int $entry_id, int $page ): string {
		$url = Screen::url( $state, $entry_id );

		if ( $page > 1 ) {
			$url = add_query_arg( 'activity_page', $page, $url );
		}

		return $url . '#logical-forms-entry-activity';
	}
}
