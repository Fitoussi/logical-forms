# Logical Forms

Logical Forms is a WordPress form builder with a visual editor, field conditional
logic, file uploads, email notifications and entry management. Optional add-ons
extend its workflows.

- [Product information](https://logicalforms.io/)
- [User documentation](https://logicalforms.io/docs/)
- [Installation and plugin details](readme.txt)

## Requirements and installation

The runtime requires WordPress 6.5 or newer and PHP 7.4 or newer. Install an
installable plugin ZIP through WordPress Plugins → Add New Plugin → Upload Plugin,
activate Logical Forms, then create a form under Logical Forms → Forms. Embed a
saved form using its Embed dialog or `[logical_forms id="FORM_ID"]`.

GitHub source archives omit runtime dependencies. Use the installable plugin
ZIP for a normal WordPress installation.

## Rebuild the front-end and admin assets

Use Node.js 24 and npm 11. From the source root, run the following commands.

```sh
npm ci
npm run build
```

`build.js` compiles the JavaScript and SCSS in `assets/` and the dashboard
sources under `src/Admin/Dashboard/` into `build/`. No store credentials or
PHP dependencies are needed for this step. Run `npm run watch` while editing.

## Runtime libraries and PHP checks

The installable Logical Forms 1.0.0 ZIP includes the PHP libraries and
autoload files under `logical-forms/vendor/`. To run this source without
access to the licensing SDK repository, extract just that directory from
the matching distribution into a fresh checkout. Set `ZIP` to the location
of your installable archive.

```sh
mkdir -p .cache/distribution
unzip "$ZIP" 'logical-forms/vendor/*' -d .cache/distribution
cp -R .cache/distribution/logical-forms/vendor .
```

Contributors with access to all repositories in `composer.json` can instead
run `composer install` in the source root. Development tools use a separate
Composer project and require PHP 8.3 or newer. For the PHP tests, place the
checkout in `wp-content/plugins/logical-forms/` under a disposable WordPress
installation. Several tests load WordPress's `WP_Error` class directly.

```sh
composer --working-dir=tools install
composer lint
composer phpcs
composer phpcompat
composer test
npm run check:public
```

See [test instructions](tests/README.md) before running integration or JavaScript
checks. These require an explicitly selected disposable WordPress installation.

## Extending Logical Forms

Extensions use PHP APIs and WordPress actions and filters. Start with the
[background action example](examples/task-action/README.md), the
[Forms API](src/Forms.php), [entry API](src/Entries.php) and
[Dashboard framework contract](src/Admin/Dashboard/README.md).
Check the implementation's permission, validation and version requirements when
calling write APIs. Examples are development references and are not loaded by Core.

## Distribution and license

Build assets and install locked production Composer dependencies before staging
an installable package. Start with a fresh staging directory and ZIP. Apply
`.distignore` to the whole tree, including `vendor/`, to omit the password
library's raw word lists and Python generators. Keep its two runtime JSON files
and third-party notices. Archive the `logical-forms/` directory and run the
[password package check](tests/README.md#password-package-check) on that ZIP.

Logical Forms is licensed under [GPL-3.0-or-later](LICENSE.md). Third-party notices
are retained under [licenses/](licenses/) and [build/licenses/](build/licenses/).
