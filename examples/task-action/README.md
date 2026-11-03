# Opt-in background provider example

`AuditTask.php` demonstrates a minimal TaskAction with a scalar prepared payload
and no external effects. It is not loaded by core. A real extension loads its class
and registers it for both public and admin/cron requests:

```php
final class AuditRegistration {

	/**
	 * Register the integration's task type for all request contexts.
	 *
	 * @param \LogicalForms\Actions\Registry $registry Shared action catalog.
	 *
	 * @return void
	 */
	public static function register( $registry ): void {
		$registered = $registry->register( new \Acme\LogicalForms\AuditTask() );

		if ( is_wp_error( $registered ) ) {
			return;
		}
	}

}

add_action( 'logical_forms_register_actions', [ AuditRegistration::class, 'register' ] );
```

Create an `acme_audit` instance through `API::add_form_action()` at a held form
version, using `name`, native `enabled` and empty `settings`. The provider declares
its `integrations` area; core has no generic integration settings editor yet.

Type properties feed the inherited `definition()`. Registry constructs a fresh
configured object per item; `prepare( $entry, $form )` reads its settings through
`get_setting()`/`get_settings()` when needed. Registration itself binds no saved
action. `execute( $payload, $context )` uses the unconfigured handler with frozen
data and must not read today's action settings.

Preparation/validation must be pure and bounded. External work belongs only in
`execute()`, after the worker has committed the execution marker and released owner
locks. Never call the worker or mail from submission hooks. `sent` is the shared
successful handoff state; this example performs no actual mail/network operation.
A real provider must honor [the task contract](../../docs/developers/notifications.md),
including retained-payload versions, uncertainty, cancellation and observer privacy.
