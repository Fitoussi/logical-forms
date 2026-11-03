# REST registration and controllers

The builder uses REST for field creation/duplication and explicitly requested
server rendering. Standard setting edits use local JavaScript previews; Save
still uses the versioned form PUT with full PHP validation. No route or guard
was removed. See [builder previews](builder-javascript.md#local-previews-and-explicit-server-refresh).

`Http/Routes` owns the current `logical-forms/v1` namespace, URL resolution and
single plugin-owned `rest_api_init` callback. `Core/Plugin` composes it with ready
form/field services and the existing runner's BackgroundRequest. It constructs
FormsController, its builder adapter and ActionWorkerController inside
`register_routes()` on `rest_api_init`, so ordinary page requests do not load them. Calling
register() again on that same bootstrap does not install another callback.

```text
Core/Plugin
  → Http/Routes::register()
    → rest_api_init → Routes::register_routes()
      → Http/FormsController::register()
      → Http/ActionWorkerController::register()
      → Http/UploadsController::register()
      → Http/SubmissionsController::register()
```

Route declarations and permission callbacks remain with their feature controllers.
There is no shared permissive permission callback or second route registry. New
controllers should be explicitly constructed and registered in Routes at REST
initialization, using dependencies supplied by Core/Plugin.
Use Routes::API_NAMESPACE when declaring routes, and Routes::url($path) for plugin
endpoint URLs; the helper delegates to WordPress rest_url() for pretty/plain
permalinks. The builder endpoint and internal worker dispatch use that same helper.
These composition classes are internal infrastructure, not replacement public
form/action APIs.

| Route under logical-forms/v1 | Methods | Controller / authorization |
| --- | --- | --- |
| /forms | GET, POST | FormsController; WordPress authentication and manage_options |
| /forms/{id} | GET, PUT | FormsController; same capability, native held version for PUT |
| /forms/{id}/builder/fields | POST | FormsController; capability, held form version and shared draft allocator |
| /forms/{id}/builder/render | POST | FormsController; capability, held version and shared provider rendering |
| /actions/worker | POST | ActionWorkerController; exact JSON-only, site-bound single-use ticket |
| /forms/{id}/fields/{field}/uploads | POST | UploadsController; signed browser session or authorized upload API origin |
| /forms/{id}/fields/{field}/uploads/{attachment} | DELETE | UploadsController; same identity and upload ownership |
| /forms/{id}/submissions | POST | SubmissionsController; signed browser/session/expiry, body/route identity and existing version/acceptance checks |

The browser submission controller delegates to the same `Submissions::request()`
workflow as native POST. Page checks, value/file recovery and final entry creation
are transport-independent; see [multi-page forms](multi-page.md). This endpoint
does not loosen protected Entry CRUD or worker-ticket permissions.

WordPress cookie-authenticated form requests retain REST nonce checks. Anonymous
worker transport does not grant anonymous form management. Administrator sessions
and REST nonces alone do not authorize worker execution. Normal global REST access
restrictions remain effective for both controllers. Endpoint URLs, request/response
shapes, error statuses, hooks and version checks are unchanged by this organization.

## Worker boundary

The composed Runner owns one Actions/BackgroundRequest. Runner::background()
shares that same internal service with ActionWorkerController; it does not create
a second coordinator/provider catalog or bypass command authorization.

- BackgroundRequest queues committed IDs, mints/sends short-lived tickets, verifies
  them without mutation through verify(array), and atomically consumes them in
  process(array) before the existing Runner executes its stored IDs.
- ActionWorkerController declares the route and adapts WP_REST_Request to credential
  values. Non-JSON bodies or extra query parameters become missing credentials and
  receive the same bounded rejection. Native rest_route is allowed for plain routing.
- Its permission callback calls the read-only verify() method. Its handler calls
  process(), which revalidates before consumption, then returns the existing bounded
  processed count in a no-store REST response. No provider runs in permission checks.
- Routes owns the lifecycle hook. Runner registers only its cron scheduling/recovery
  hooks; BackgroundRequest registers no REST hooks and constructs no REST responses.

Cron fallback, immediate request chaining, synchronous Email, execution claims and
markers, outcomes and manual recovery still share the same runner. No admin-ajax
adapter, route compatibility layer, migration or new table is introduced.

See the [forms contract](forms.md), [Notifications/worker contract](notifications.md)
and [Actions contract](actions.md) for feature APIs, limits and hook signatures.
