<?php
/**
 * Final-submit verification, separate from entry value processing.
 *
 * @package LogicalForms\Submissions
 */

namespace LogicalForms\Submissions;

use LogicalForms\Captcha\Settings;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Captcha as CaptchaField;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verify outside persistence locks and never retain provider tokens.
 */
final class Captcha {

	/**
	 * Detect whether the saved form requires final-submit verification.
	 *
	 * @param array $form Current public form.
	 *
	 * @return bool Whether a CAPTCHA field is configured.
	 */
	public static function is_required( array $form ): bool {
		return in_array( 'captcha', array_column( $form['definition']['fields'], 'type' ), true );
	}

	/**
	 * Verify the single unconditional challenge against current configuration.
	 *
	 * @param Registry $registry Registered configured fields.
	 * @param array    $form Public saved form.
	 * @param array    $tokens Browser-only tokens, excluded from entry data.
	 * @param string   $identity Stable provider retry identity.
	 * @param string   $attempt_key Signed attempt hash, independent of the values.
	 * @param int      $attempt_expires Signed expiration timestamp.
	 *
	 * @return true|\WP_Error Safe field failure.
	 */
	public static function verify( Registry $registry, array $form, array $tokens, string $identity, string $attempt_key, int $attempt_expires ) {
		$fields  = [];
		$captcha = null;

		foreach ( $form['definition']['fields'] as $id => $configuration ) {
			if ( 'captcha' === $configuration['type'] ) {
				$captcha = $registry->create_from_saved( $id, $configuration );
			}
		}

		if ( null === $captcha ) {
			return true;
		}

		if ( is_wp_error( $captcha ) ) {
			return $captcha;
		}

		foreach ( $form['definition']['fields'] as $id => $configuration ) {
			$field = $registry->create_from_saved( $id, $configuration );

			if ( is_wp_error( $field ) ) {
				return $field;
			}

			$fields[ $id ] = $field;
		}

		$result = $registry->validate_instance_limits( $form['definition']['fields'] );

		if ( true === $result ) {
			$result = CaptchaField::validate_form( $fields, $form['definition']['layout'], $form['definition']['settings']['pagination'] ?? [] );
		}

		$id    = $captcha->get_id();
		$token = $tokens[ $id ] ?? '';

		if ( true === $result && ( count( $tokens ) > 1 || ! is_string( $token ) || strlen( $token ) > 2048 ) ) {
			$result = new \WP_Error( 'logical_forms_captcha_missing', __( 'Please complete verification and try again.', 'logical-forms' ) );
		}

		if ( true === $result ) {
			$provider = Settings::provider();
			$result   = is_wp_error( $provider ) ? $provider : $provider->verify(
				$token,
				[
					'action'          => 'logical_forms_' . $form['id'],
					'identity'        => $identity,
					'attempt_key'     => $attempt_key,
					'attempt_expires' => $attempt_expires,
				]
			);
		}

		// Extensions receive a safe outcome, never credentials or the response token.
		do_action( 'logical_forms_captcha_verified', $form['id'], $id, true === $result, is_wp_error( $result ) ? $result->get_error_code() : '' );

		if ( true !== $result ) {
			$code     = is_wp_error( $result ) ? $result->get_error_code() : 'logical_forms_captcha_invalid';
			$statuses = [
				'logical_forms_captcha_service'       => 503,
				'logical_forms_captcha_configuration' => 503,
				'logical_forms_captcha_attempt_limit' => 429,
			];
			return new \WP_Error(
				'logical_forms_entry_validation',
				__( 'Please review verification before submitting.', 'logical-forms' ),
				[
					'status' => $statuses[ $code ] ?? 422,
					'fields' => [
						$id => [
							'code'    => $code,
							'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Please complete verification and try again.', 'logical-forms' ),
						],
					],
				]
			);
		}

		return true;
	}
}
