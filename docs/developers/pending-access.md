# Pending account access

Core's `Accounts\PendingAccess` is a small authentication guard, registered directly
after the runtime autoloader in `logical-forms.php`, before WordPress resolves the
current user. It does not depend on the registration add-on, its journal, database
installation, a form, or Core's later `init` composition.

An account is restricted when either the native user-meta marker
`_lforms_registration_pending` is truthy or its current-site roles contain
`lforms_registration_pending`. These are the existing registration contract;
this extraction introduces no new marker or conversion. Checking both preserves
restrictions if only the role or marker remains. The guard uses normal cached
WordPress user/meta reads and never enumerates accounts or queries the journal.

Named callbacks reject password/email authentication, authenticated-cookie current
user resolution, capabilities and application-password availability. Registration
is idempotent. Active users without either restriction keep native behavior.

User Registration continues to own account insertion, pending-state writes, role
assignment, verification, approval policy, email, cancellation and staff tools.
Only its authorized activation workflow clears the marker and restricted role.
Core never silently activates, deletes or repairs accounts when an add-on is
disabled. Its guard also covers canceled/interrupted accounts retaining the marker.

When Core is active, User Registration delegates guard registration to this class.
When Core is absent, its small standalone `Access` fallback retains equivalent
protection. Thus either active plugin can enforce the durable restriction.
With **both plugins inactive**, neither can enforce it; WordPress can authenticate
the native account, whose restrictive role persists. This boundary is documented;
there is no automatically installed persistent MU plugin. Reactivate the add-on
to resume its account verification and management workflow.
