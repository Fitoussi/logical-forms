<?php
/**
 * Administrator CAPTCHA credentials and an explicit saved-configuration test.
 *
 * @package LogicalForms\Admin\Settings
 */

namespace LogicalForms\Admin\Settings;

use LogicalForms\Http\RequestFields;
use LogicalForms\Admin\HelpLinks;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Captcha\Settings;
use LogicalForms\Fields\Captcha;
use LogicalForms\Http\Routes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapt the product-owned option to the existing settings renderer.
 */
final class CaptchaTab {

	/**
	 * Process a nonce-protected credentials command without echoing a saved secret.
	 *
	 * @return array|\WP_Error Page feedback.
	 */
	public static function load() {
		Page::enqueue();

		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_captcha_permission', __( 'You cannot manage CAPTCHA settings.', 'logical-forms' ) );
		}

		$message = '';

		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) && isset( $_POST['captcha_settings'] ) ) {
			$nonce = RequestFields::post_nonce( '_captcha_nonce' );

			if ( ! wp_verify_nonce( $nonce, 'logical_forms_captcha_settings' ) || ! is_array( $_POST['captcha_settings'] ) ) {
				return new \WP_Error( 'logical_forms_captcha_nonce', __( 'Reload this page before saving CAPTCHA settings.', 'logical-forms' ) );
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings validates native types and keys before saving.
			$result  = Settings::save( wp_unslash( $_POST['captcha_settings'] ) );
			$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'CAPTCHA settings saved.', 'logical-forms' );
		}

		return [ 'data' => [ 'message' => $message ] ];
	}

	/**
	 * Render the fixed interface in PHP, enhancing only the provider widget/test.
	 *
	 * @param array    $view Prepared page feedback.
	 * @param Controls $ui Shared native controls.
	 *
	 * @return void
	 */
	public static function render( array $view, Controls $ui ): void {
		$settings     = Settings::get();
		$provider     = Settings::provider();
		$secret_saved = '' !== $settings['secret_key'];
		echo '<section class="logical-forms-plugin-settings logical-forms-captcha-settings" aria-label="' . esc_attr__( 'Captcha', 'logical-forms' ) . '">';
		echo '<h2 class="logical-forms-plugin-title">' . esc_html__( 'Captcha', 'logical-forms' ) . '</h2>';
		echo '<p class="logical-forms-plugin-intro">' . esc_html__( 'Configure Cloudflare Turnstile, then add a CAPTCHA field to each form you want to protect.', 'logical-forms' ) . '</p>';
		HelpLinks::render(
			[
				[
					'label' => __( 'Set up Cloudflare Turnstile', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/captcha-settings/#keys',
				],
				[
					'label' => __( 'Get Turnstile keys', 'logical-forms' ),
					// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Admin setup link; no remote asset is loaded.
					'url'   => 'https://dash.cloudflare.com/?to=/:account/turnstile',
				],
			]
		);

		if ( ! empty( $view['data']['message'] ) ) {
			echo '<div role="status">' . esc_html( $view['data']['message'] ) . '</div>';
		}

		echo '<div class="logical-forms-plugin-sections"><section class="logical-forms-plugin-section" aria-labelledby="logical-forms-captcha-configuration"><h2 id="logical-forms-captcha-configuration">' . esc_html__( 'Configuration', 'logical-forms' ) . '</h2><div><form method="post">';
		wp_nonce_field( 'logical_forms_captcha_settings', '_captcha_nonce' );
		$ui->select(
			[
				'id'      => $ui->id( 'captcha-provider' ),
				'name'    => 'captcha_settings[provider]',
				'label'   => __( 'Provider', 'logical-forms' ),
				'value'   => 'turnstile',
				'options' => [ 'turnstile' => 'Cloudflare Turnstile' ],
			]
		);
		$ui->input(
			[
				'id'         => $ui->id( 'captcha-site-key' ),
				'name'       => 'captcha_settings[site_key]',
				'label'      => __( 'Site key', 'logical-forms' ),
				'value'      => $settings['site_key'],
				'attributes' => [ 'autocomplete' => 'off' ],
			]
		);
		$ui->input(
			[
				'id'          => $ui->id( 'captcha-secret-key' ),
				'name'        => 'captcha_settings[secret_key]',
				'label'       => __( 'Secret key', 'logical-forms' ),
				'type'        => 'password',
				'value'       => '',
				'description' => $secret_saved ? __( 'Secret key saved. Enter a new key to replace it.', 'logical-forms' ) : __( 'Enter the secret from your Turnstile widget.', 'logical-forms' ),
				'attributes'  => [
					'autocomplete' => 'new-password',
					'placeholder'  => $secret_saved ? '••••••••' : '',
				],
			]
		);
		$ui->checkbox(
			[
				'id'    => $ui->id( 'captcha-clear-secret' ),
				'name'  => 'captcha_settings[clear_secret]',
				'label' => __( 'Remove saved secret', 'logical-forms' ),
				'value' => '1',
			]
		);
		$ui->select(
			[
				'id'      => $ui->id( 'captcha-theme' ),
				'name'    => 'captcha_settings[theme]',
				'label'   => __( 'Default theme', 'logical-forms' ),
				'value'   => $settings['theme'],
				'options' => [
					'auto'  => __( 'Automatic', 'logical-forms' ),
					'light' => __( 'Light', 'logical-forms' ),
					'dark'  => __( 'Dark', 'logical-forms' ),
				],
			]
		);
		echo '<div class="logical-forms-save"><button type="submit" class="button button-primary logical-forms-button">' . esc_html__( 'Save settings', 'logical-forms' ) . '</button></div></form></div></section>';
		echo '<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-captcha-verification"><h2 id="logical-forms-captcha-verification">' . esc_html__( 'Verification', 'logical-forms' ) . '</h2><div>';

		if ( is_wp_error( $provider ) ) {
			echo '<p>' . esc_html__( 'Save both keys to test verification.', 'logical-forms' ) . '</p>';
		} else {
			Captcha::enqueue( true );
			$options = $provider->public_options( [ 'action' => 'logical_forms_setup' ] );
			echo '<div data-captcha data-captcha-test data-captcha-options="' . esc_attr( wp_json_encode( $options ) ) . '" data-test-url="' . esc_url( Routes::url( 'captcha/test' ) ) . '" data-test-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"><div data-captcha-widget></div><input type="hidden" data-captcha-token value=""><div data-captcha-status role="status" aria-live="polite"></div><button type="button" class="button logical-forms-button" data-captcha-test-button>' . esc_html__( 'Test configuration', 'logical-forms' ) . '</button></div>';
		}

		HelpLinks::render(
			[
				[
					'label' => __( 'Troubleshoot CAPTCHA', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/troubleshoot-captcha/',
				],
			]
		);
		echo '</div></section></div></section>';
	}
}
