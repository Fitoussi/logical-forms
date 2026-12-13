<?php
/**
 * Internal notes card and native entry note commands.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\Entries\Notes as EntryNotes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep internal note commands scoped to the entry detail screen.
 */
final class Notes {

	/**
	 * Show internal notes below the submitted values.
	 *
	 * @param array $entry Authorized entry.
	 * @param array $form Owning form.
	 * @param array $context Validated navigation context.
	 *
	 * @return void
	 */
	public static function render( array $entry, array $form, array $context ): void {
		$notes = EntryNotes::for_entry( $entry['id'] );

		if ( is_wp_error( $notes ) ) {
			echo '<p>' . esc_html( $notes->get_error_message() ) . '</p>';
			return;
		}

		$action = admin_url( 'admin-post.php' );

		if ( ! $notes ) {
			echo '<p class="logical-forms-entry-muted">' . esc_html__( 'No notes yet.', 'logical-forms' ) . '</p>';
		}

		foreach ( $notes as $note ) {
			$author = get_userdata( (int) $note['user_id'] );
			?>
			<div class="logical-forms-entry-note">
				<div class="logical-forms-entry-note-header">
					<strong><?php echo esc_html( $author ? $author->display_name : __( 'Deleted user', 'logical-forms' ) ); ?></strong>
					<span><?php echo esc_html( Display::date( $note['created_at'] ) ); ?></span>
				</div>
				<p class="logical-forms-entry-note-body"><?php echo esc_html( $note['body'] ); ?></p>
				<form method="post" action="<?php echo esc_url( $action ); ?>">
					<?php self::fields( $entry['id'], $form['id'], $context['list'], 'delete', (string) $note['id'] ); ?>
					<button class="button logical-forms-entry-note-delete" type="submit"><?php esc_html_e( 'Delete note', 'logical-forms' ); ?></button>
				</form>
			</div>
			<?php
		}

		if ( count( $notes ) >= EntryNotes::LIMIT ) {
			echo '<p>' . esc_html__( 'This entry already has 100 notes. Delete a note before adding another.', 'logical-forms' ) . '</p>';
			return;
		}

		?>
		<form class="logical-forms-entry-note-form" method="post" action="<?php echo esc_url( $action ); ?>">
			<?php self::fields( $entry['id'], $form['id'], $context['list'], 'add', bin2hex( random_bytes( 16 ) ) ); ?>
			<label for="logical-forms-entry-note"><?php esc_html_e( 'New note', 'logical-forms' ); ?></label>
			<textarea id="logical-forms-entry-note" name="note" rows="3" maxlength="<?php echo esc_attr( (string) EntryNotes::MAX_LENGTH ); ?>" required></textarea>
			<button class="button button-secondary" type="submit"><?php esc_html_e( 'Add note', 'logical-forms' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Bind the note operation to its entry and target.
	 *
	 * @param int    $entry_id Entry identity.
	 * @param int    $form_id Owning form.
	 * @param array  $state Validated navigation.
	 * @param string $operation Supported note command.
	 * @param string $target Note ID or unique add request key.
	 *
	 * @return void
	 */
	private static function fields( int $entry_id, int $form_id, array $state, string $operation, string $target ): void {
		$fields = [
			'action'     => 'lforms_entry_note',
			'entry_id'   => $entry_id,
			'form_id'    => $form_id,
			'list_state' => wp_json_encode( $state ),
			'operation'  => $operation,
			'target'     => $target,
		];

		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}

		wp_nonce_field( 'lforms_entry_note_' . $operation . '_' . $entry_id . '_' . $target, '_wpnonce', false );
	}

	/**
	 * Authorize a note command, then redirect back to the same entry.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$keys   = [
			'entry_id',
			'form_id',
			'operation',
			'target',
			'_wpnonce',
			'list_state',
			'note',
		];
		$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The operation and entry bound nonce is verified below before the write.
		$input   = wp_unslash( array_intersect_key( $_POST, array_flip( $keys ) ) );
		$id      = Screen::integer( $input['entry_id'] ?? '' );
		$form_id = Screen::integer( $input['form_id'] ?? '' );
		$command = $input['operation'] ?? '';
		$target  = $input['target'] ?? '';
		$nonce   = is_string( $input['_wpnonce'] ?? null ) ? sanitize_text_field( $input['_wpnonce'] ) : '';
		$allowed = [ 'add', 'delete' ];

		if (
			'POST' !== $method
			|| ! current_user_can( 'manage_options' )
			|| ! $id
			|| ! $form_id
			|| ! in_array( $command, $allowed, true )
			|| ! is_string( $target )
			|| ! wp_verify_nonce( $nonce, 'lforms_entry_note_' . $command . '_' . $id . '_' . $target )
		) {
			wp_die( esc_html__( 'This note request could not be verified.', 'logical-forms' ), '', [ 'response' => 403 ] );
		}

		$serialized = $input['list_state'] ?? '';
		$decoded    = is_string( $serialized ) && strlen( $serialized ) <= 4096 ? json_decode( $serialized, true, 8 ) : null;
		$state      = is_array( $decoded ) ? Screen::state( $decoded ) : Screen::invalid();

		if ( is_wp_error( $state ) || ( $state['form_id'] && $state['form_id'] !== $form_id ) ) {
			wp_die( esc_html__( 'This entry context is invalid.', 'logical-forms' ), '', [ 'response' => 400 ] );
		}

		if ( 'add' === $command && is_string( $input['note'] ?? null ) ) {
			$result = EntryNotes::add( $id, $form_id, $input['note'], $target );
		} elseif ( 'delete' === $command && Screen::integer( $target ) ) {
			$result = EntryNotes::delete( $id, $form_id, (int) $target );
		} else {
			$result = Screen::invalid();
		}

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', [ 'response' => (int) ( $result->get_error_data()['status'] ?? 400 ) ] );
		}

		wp_safe_redirect( Screen::url( $state, $id ) . '#logical-forms-entry-notes', 303 );
		exit;
	}
}
