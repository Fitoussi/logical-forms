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
	 * Verify the single unconditional challenge against current configuration.
	 *
	 * @param Registry $registry Registered configured fields.
	 * @param array    $form Public saved form.
	 * @param array    $tokens Browser-only tokens, excluded from entry data.
	 * @param string   $identity Stable submission identity.
	 *
	 * @return true|\WP_Error Safe field failure.
	 */
	public static function verify( Registry $registry, array $form, array $tokens, string $identity ) {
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
					'action'   => 'logical_forms_' . $form['id'],
					'identity' => $identity,
				]
			);
		}

		// Extensions receive a safe outcome, never credentials or the response token.
		do_action( 'logical_forms_captcha_verified', $form['id'], $id, true === $result, is_wp_error( $result ) ? $result->get_error_code() : '' );

		if ( true !== $result ) {
			$unavailable_codes = [ 'logical_forms_captcha_service', 'logical_forms_captcha_configuration' ];
			$status            = is_wp_error( $result ) && in_array( $result->get_error_code(), $unavailable_codes, true ) ? 503 : 422;
			return new \WP_Error(
				'logical_forms_entry_validation',
				__( 'Please review verification before submitting.', 'logical-forms' ),
				[
					'status' => $status,
					'fields' => [
						$id => [
							'code'    => is_wp_error( $result ) ? $result->get_error_code() : 'logical_forms_captcha_invalid',
							'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Please complete verification and try again.', 'logical-forms' ),
						],
					],
				]
			);
		}

		return true;
	}
}
