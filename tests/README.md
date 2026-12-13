# Logical Forms tests

The test tree contains standalone PHP suites, Node JavaScript suites and
WordPress integration fixtures. Fixture values are synthetic. Some
integration checks deliberately accept only a named disposable environment;
their guards must remain in place.

## Standalone checks

Install the locked dependencies described in the [source README](../README.md),
then run from the plugin root:

```sh
composer lint
composer phpcs
composer phpcompat
composer test
composer format-tests
npm run check:public
```

`composer test` runs each `tests/unit/*.php` suite in a separate process.
Formatting tests can create ignored diagnostic output.

## JavaScript and WordPress fixtures

The full JavaScript suite requires WP-CLI on PATH, PHP GD, an administrator
account and a disposable WordPress installation with loopback URLs. Activate
this checkout and Logical Forms Pro for the Date, Time and Repeater fixtures.

```sh
npm run test:js -- --path=/path/to/disposable-wordpress --user=admin
```

The runner rebuilds assets, creates fresh fixtures and removes its own fixture
records afterward. Inspect the runner and the selected fixture's environment
checks before execution. A failed cleanup can retain evidence for inspection.

## Integration checks

Read each harness's required environment variables, fixture setup and cleanup
before execution. Some fixtures require specific add-ons or an isolated database.

The optional `tools/wp-local` launcher accepts either an explicitly configured
`LFORMS_WORDPRESS_PATH` for WP-CLI on PATH, or `LFORMS_WP_CLI_WRAPPER` pointing to
an external Bash wrapper. Arguments are forwarded unchanged. Configure the chosen
disposable installation explicitly; the launcher has no default site.

Never run stateful fixtures against production or retained development data.
Do not remove host/database identity guards to force a fixture to run. Intercept
outbound mail and network activity where the fixture requires it and remove only
fixture-owned records, accounts, files and temporary hooks after verification.

## Password package check

Use a fresh disposable WordPress site with no other plugins active. Set
`WP_PATH` to its root and `ZIP` to the absolute path of the new installable
archive. Run from the source checkout with WP-CLI and PHP ZipArchive.

```sh
wp --path="$WP_PATH" plugin install "$ZIP" --activate
wp --path="$WP_PATH" eval-file tests/integration/package-password.php "$ZIP"
```

The check rejects raw word lists and generator directories, verifies the
packaged runtime dictionaries against the installation and tests password
validation without creating users or saving submissions.

## Repository disclosure check

`npm run check:public` checks current source files for internal-only paths and
selected disclosure patterns. Run `npm run check:public -- --staged` to inspect
the complete Git index that a commit would publish. Deleted working files can
still exist in the index until their removals are staged. Inspect the actual diff
as well; automated checks do not establish complete secret or privacy clearance.
