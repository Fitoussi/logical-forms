# Opt-in background provider example

`AuditTask.php` demonstrates a minimal TaskAction with a scalar prepared payload
and no external effects. It is not loaded by core. A real extension loads its class
and registers it for both public and admin/cron requests:

```php
add_action( 'logical_forms_register_actions', static function ( $registry ) {
	$registered = $registry->register( new \Acme\LogicalForms\AuditTask() );

	if ( is_wp_error( $registered ) ) {
		return;
	}
} );
```

Create an `acme_audit` instance through `API::add_form_action()` at a held form
version, using `name`, native `enabled` and empty `settings`. The provider declares
its `integrations` area; core has no generic integration settings editor yet.

Preparation/validation must be pure and bounded. External work belongs only in
`execute()`, after the worker has committed the execution marker and released owner
locks. Never call the worker or mail from submission hooks. `sent` is the shared
successful handoff state; this example performs no actual mail/network operation.
A real provider must honor [the task contract](../../docs/developers/notifications.md),
including retained-payload versions, uncertainty, cancellation and observer privacy.
