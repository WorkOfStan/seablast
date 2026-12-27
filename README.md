# Seablast for PHP

[![Total Downloads](https://img.shields.io/packagist/dt/seablast/seablast.svg)](https://packagist.org/packages/seablast/seablast)
[![Latest Stable Version](https://img.shields.io/packagist/v/seablast/seablast.svg)](https://packagist.org/packages/seablast/seablast)
[![Polish the code](https://github.com/WorkOfStan/seablast/actions/workflows/polish-the-code.yml/badge.svg)](https://github.com/WorkOfStan/seablast/actions/workflows/polish-the-code.yml)

Seablast is a minimalist PHP MVC framework installed with [Composer](https://getcomposer.org/).
It helps you build complex web applications while keeping their structure simple and maintainable:

- configure routes for the built-in controller,
- add models for your application's business logic,
- optionally customize the bundled view templates.

Configuration connects these components, so you can build your application without writing a custom controller.

Core supplies request handling, database adapters, logging, and error responses; optional
[Auth](https://github.com/WorkOfStan/seablast-auth) and
[I18n](https://github.com/WorkOfStan/seablast-i18n) packages add identity and language support.

## Documentation

Choose a guide for your task:

- [Application guide](AGENT-STARTER-KIT.md): build or migrate an application.
- [Poseidon administration](src/Admin/ADMINISTRATION.md): configure table permissions, inline editing, reports and uploads.
- [Architecture](src/README.md): core components and request/response lifecycle.
- [Security reference](SECURITY.md): trust boundaries, sessions, CSRF, headers, and deployment.
- [Maintainer guide](AGENTS.md): repository conventions, invariants, and testing.

## Installation

Start from the [Seablast Dist template](https://github.com/WorkOfStan/seablast-dist) where everything is prepared.

Or add the Seablast framework package to an existing Composer project:

```sh
composer require seablast/seablast
```

Then configure the application as below, make `cache/` and `log/` writable by PHP, and
route web requests to `vendor/seablast/seablast/index.php`. Protect configuration,
source, logs, and private storage from direct web access; see the
[deployment safeguards](SECURITY.md#deployment-safeguards).

## Configuration

Existing configuration files run from lowest to highest priority:

1. [conf/default.conf.php](conf/default.conf.php) (default Seablast parameters)
2. `APP_DIR/vendor/seablast/auth/conf/app.conf.php` (automatic, if present)
3. `APP_DIR/vendor/seablast/i18n/conf/app.conf.php` (automatic, if present)
4. `APP_DIR/conf/app.conf.php` (optional, app parameters)
5. `APP_DIR/conf/app.conf.local.php` (optional, environment parameters)

Each returns a callable receiving `SeablastConfiguration`. For example:

```php
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;

return static function (SeablastConfiguration $SBConfig): void {
    $SBConfig
        ->setArrayString(SeablastConstant::SB_ALLOWED_HOSTS, ['app.example.com'])
        ->setInt(SeablastConstant::SB_WEB_FORCE_ASSET_VERSION, 1)
        ->setArrayArrayString(SeablastConstant::APP_MAPPING, '/', [
            'model' => '\App\Models\HomeModel', // class name of the model,
            'template' => 'home',
        ]);
};
```

`set*()` replaces values; `setArrayArrayString()` replaces one property/key entry.
`addArrayString()` appends strings and initializes a missing property;
`addArrayArrayString()` merges strings into a property/key entry, initializing it
when absent. Reuse `SeablastConstant`, `AuthConstant`, and `I18nConstant` for existing
settings; new application configuration keys must not use the framework's `SB` prefix.

### Database adapters

The lazy `mysqli()` and `pdo()` adapters read `APP_DIR/conf/phinx.local.php`.
`SB_PHINX_ENVIRONMENT` selects the environment (`development` in defaults); only
when absent does Phinx's `environments.default_environment` apply.

Applications can also manage their own database connections without using Seablast's
adapters. If such a connection throws a `PDOException`, Seablast reports the original
exception without opening its own database connection just to display SQL diagnostics.
It marks its PDO debug panel as having an error only if its PDO adapter already exists.

<!-- TODO remove in 0.3.x -->

`dbms()`/`dbmsStatus()` are deprecated aliases for the MySQLi APIs.

### Server logging

Optionally set `SB_LOG_DIRECTORY` to change the default `APP_DIR . '/log'` location for framework
and query logs. Use `Tracy\Debugger::log()` with an explicit `Tracy\ILogger` severity;
the configured SeablastLogger respects `SB_LOGGING_LEVEL`. Never log secrets.
Complete model results and view parameters are not logged, but level 5 enables
Tracy dumps containing them. Protect SQL logs and diagnostics with suitable access
and retention controls.

Hostname lookups are enabled by default. With `seablast/logger` 2.0.8 or later,
use `$SBConfig->flag->deactivate(SeablastConstant::FLAG_LOG_REVERSE_DNS);` in your app
configuration to skip lookups and log the remote IP address directly.

### Allowed request hosts

Set `SB_ALLOWED_HOSTS` to exact public hosts, including explicit ports. An empty
list validates syntax but does not enforce host membership.
See [host validation and examples](SECURITY.md#allowed-request-hosts).

### Reverse proxies and session cookies

Trust only explicitly configured proxy IPs. Session cookies default to host-only,
HttpOnly, SameSite=Lax, and Secure on verified HTTPS. Debug and maintenance bypass
require an explicit client allow-list, including localhost.
See [proxy trust, cookie settings, and upgrade requirements](SECURITY.md#reverse-proxies-and-session-cookies).

### Potentially stateless pages

Routes use `session => required` by default. Use `auto` only when the model and
layout tolerate session-free requests and null CSRF tokens; request state or a
token before protected interactions.
See [session triggers and CSRF bootstrap](SECURITY.md#potentially-stateless-pages).

### Browser security headers

Dynamic responses default to same-origin framing, nosniff, referrer protection,
and no-store. Content restrictions are report-only; review integrations before
enforcement. Never publicly cache personalized or token-bearing responses.
See [CSP, nonces, cache policy, and custom renderers](SECURITY.md#browser-security-headers).

### Browser error reporting

The browser-side JavaScript class `ErrorLogger` writes messages to the browser's
developer console. With a CSRF token, it can also send them to `/api/sb/error`.
Ingestion is enabled by default with field, body, and rate limits.
See [client usage, limits, storage, and HTTP errors](SECURITY.md#browser-error-reporting).

## Routing

Reserve `/api/sb/` for Seablast. Since 0.2.24, bundled clients use `/api/sb/csrf`,
`/api/sb/error` and `/api/sb/poseidon`. Their previous paths `/api/csrf`, `/api/error`
and `/api/poseidon` are deprecated but still dispatch directly to the same models by default.
Row operations and uploads are available only at `/api/sb/table-row` and `/api/sb/table-upload`.

When upgrading, update custom clients and review route overrides and proxy rules.
Each default mapping is independent. If you restrict a Seablast endpoint, apply the
restriction to both paths while the deprecated path is in use.

Routes in `APP_MAPPING` match exact paths after removing the application base path
and one trailing slash; an empty path becomes `/`. There is no method-based dispatch:
use separate paths or branch on `REQUEST_METHOD` in the model.

| Mapping key | Meaning                                                                                  |
| ----------- | ---------------------------------------------------------------------------------------- |
| `model`     | (optional) Fully qualified application model class; omit for template-only routes        |
| `template`  | (optional) One Latte template name without `.latte`                                      |
| `roleIds`   | (optional) Comma-separated allowed role IDs; requires an identity manager                |
| `id`        | (optional) Name of a required GET parameter; validated int in `SB_GET_ARGUMENT_ID`       |
| `code`      | (optional) Name of a required GET parameter; restricted string in `SB_GET_ARGUMENT_CODE` |
| `session`   | (optional) `required` (default) or `auto`; other values are configuration errors         |

Missing routes fall back to `/error`, including missing API routes; this does not
create a JSON error automatically. The default `/error` mapping uses `session => auto`.
Missing required parameters select a 404.

- `id` accepts signed decimal integers within PHP's integer range, then stores an
  int in `SB_GET_ARGUMENT_ID`. Whitespace, leading zeros, arrays, and overflow select
  a 404. Zero and negative values are allowed by routing.
- `code` rejects empty values, controls, quotes (including backticks), backslashes,
  semicolons, `#`, and SQL comment markers. Models still validate domain-specific values.
- Models enforce identifier ranges (such as positive IDs), optional parameters,
  resource access, and HTTP methods. For example, an optional `?id=` needs local validation.

For a complete mapping example and session adoption steps, see
[application routing](AGENT-STARTER-KIT.md#routing).

## Model

SeablastModel uses model field in APP_MAPPING to invoke the model in the App.
**Model transforms input into knowledge**, therefore the invoked class MUST have a public method `knowledge()` and expect SeablastConfiguration as a constructor argument.

The easies way to build application models is to follow [SeablastModelInterface](src/SeablastModelInterface.php):
`__construct(SeablastConfiguration $configuration, Superglobals $superglobals)`
and `knowledge(): stdClass`. Return an object, not an array. The wrapper overwrites
`csrfToken` (active session's `sb_json` token, otherwise null).

| Result property  | Behavior                                                                                  |
| ---------------- | ----------------------------------------------------------------------------------------- |
| `rest`           | Render this object or array as JSON                                                       |
| `httpCode`       | Set HTTP status; HTML errors (`>= 400`) select the `error` template                       |
| `redirectionUrl` | Send Location and render `redirection.latte`; default 301, allowed 301/302/303/307/308    |
| `title`          | Page title in `BlueprintWeb.latte`                                                        |
| `noStore`        | Boolean true forces `Cache-Control: no-store` over global policy for a sensitive response |

Set either `rest` for JSON or `redirectionUrl` for a redirect. Leave both unset
to render HTML. See [how the view selects a response](src/README.md#request-flow).

JSON always uses
`Content-Type: application/json; charset=utf-8`, including Tracy development mode.
The [application guide](AGENT-STARTER-KIT.md#models-and-responses) covers implementation.

## View

Template lookup is relative to the working directory, in this order:

1. `../../../<LATTE_TEMPLATE>/<template>.latte`
2. `<LATTE_TEMPLATE>/<template>.latte`

With `LATTE_TEMPLATE = 'views'` and the normal vendor working directory, these are
the application's `views/`, then the library's `views/`. Changing `LATTE_TEMPLATE`
changes both paths; there is no additional fallback to bundled `views/`. <!-- TODO use literal for bundled views so that LATTE_TEMPLATE set-up just the app folder structure -->
Missing files raise `MissingTemplateException`. Test lookup and inheritance when
changing the bootstrap location. The view supplies `configuration` and the request's
`cspNonce`, overwriting model-provided values.

Extend the bundled layout with `{layout '../vendor/seablast/seablast/views/BlueprintWeb.latte'}`,
and override `nav.latte`/`footer.latte` as needed. Define `SB_WEB_FORCE_ASSET_VERSION`
explicitly: the layout requires it and defaults do not set it. See
[template integration](AGENT-STARTER-KIT.md#templates-and-assets) and the
[nonce policy](SECURITY.md#browser-security-headers).

The bundled `inherite.latte` include fallback uses Latte `{try}` and can hide a
compilation error in an application `nav.latte` or `footer.latte` by displaying the
bundled version. Check the override itself when unexpected default content appears.

## Administration

<!-- Keep links to the former README sections working. -->

<a id="core-concepts"></a>
<a id="1-granting-table-access-to-a-role"></a>
<a id="2-defining-viewable-columns-read-only"></a>
<a id="3-defining-editable-columns-write"></a>
<a id="4-important-rule-column-exclusivity"></a>
<a id="6-configuration-overview"></a>
<a id="7-typical-workflow-adding-a-new-table"></a>
<a id="syntax"></a>
<a id="syntax-1"></a>
<a id="syntax-2"></a>
<a id="meaning"></a>
<a id="meaning-1"></a>
<a id="meaning-2"></a>
<a id="example"></a>
<a id="example-1"></a>
<a id="example-2"></a>
<a id="reason"></a>
<a id="summary"></a>
<a id="5-granting-insertdelete-row-permissions-on-a-table-to-a-role"></a>
<a id="syntax-3"></a>
<a id="admin-table-configuration"></a>
<a id="administration-menu-and-reports"></a>
<a id="automatically-detected-boolean-fields"></a>
<a id="color-editor-for-selected-fields"></a>
<a id="uploads-in-admin-cells"></a>

[Poseidon](src/Admin/ADMINISTRATION.md) is the bundled administration page at `/poseidon`.
Use the guide to [grant table and column access](src/Admin/ADMINISTRATION.md#admin-table-configuration),
[enable row operations](src/Admin/ADMINISTRATION.md#inserting-and-deleting-rows),
[add reports](src/Admin/ADMINISTRATION.md#administration-menu-and-reports) or
[configure uploads](src/Admin/ADMINISTRATION.md#uploads-in-admin-cells).

## Authentication and authorisation

- **Route access.** The `roleIds` setting supports only an allow-list. This route
  mapping entry allows signed-in users with role ID `1` or `2`:

  ```php
  'roleIds' => '1,2', // comma delimited roleIds permitted to access the route,
  ```

- **Menu visibility.** Your application chooses which links to show. For example,
  it can hide “Sign in” once a user signs in. Users can still visit a URL directly,
  so protect restricted pages in the route mapping.
- **Groups.** A signed-in user has one role and can belong to several groups.
  Your application can use group membership to offer a promotion or grant access
  to subscriber content.

To enable role-based access control, set `SB_IDENTITY_MANAGER` to the name of an
application-supplied class that implements the installed
[`IdentityManagerInterface`](https://github.com/WorkOfStan/seablast-interfaces/blob/main/src/IdentityManagerInterface.php).
Seablast constructs the manager with `$configuration->mysqli()` and calls
`setTablePrefix()` and `setCookiePath()` if the manager provides them.
For a signed-in user, Seablast activates `FLAG_USER_IS_AUTHENTICATED`, sets
`USER_ID`, `USER_ROLE_ID`, and `USER_GROUPS`, and passes the user ID to database logging.

If a visitor opens a protected route before signing in, Seablast uses the route
named by `APP_MAPPING_401` when configured. Otherwise it returns **401 Unauthorized**.
A signed-in user whose role is outside the route's allow-list gets **403 Forbidden**.

## Security

Use [SECURITY.md](SECURITY.md) as the shared security configuration and deployment
reference. Protected submissions must validate `sb_json` CSRF tokens; ordinary
forms and multipart endpoints require manual validation. Keep private files out
of direct web access and validate authorization separately from CSRF.

See [JSON and form requirements](SECURITY.md#forms-json-apis-and-csrf),
[deployment safeguards](SECURITY.md#deployment-safeguards), and
[maintenance access](SECURITY.md#maintenance-mode).

## Stack

- PHP >=7.2 <8.6
- [Latte](http://latte.nette.org/) `>=2.10.8 <3.1`: For templating.
- [MySQL](https://dev.mysql.com/)/[MariaDB](http://mariadb.com): For database backend.
- [Tracy](https://github.com/nette/tracy) `^2.9.8 || ^2.10.9 || ^2.11.0`: For debugging.
- [Nette\SmartObject](https://doc.nette.org/en/3.0/smartobject): A trait that helps enforce strict PHP behavior. <!-- TODO obsoleted in PHP/8.4, so remove eventually -->
- [jQuery](https://jquery.com/) 3.7.1 is still loaded by BlueprintWeb for legacy applications and optional ULS.
  Reliance on this shared include in application scripts is deprecated.
- [Universal Language Selector jQuery library](https://github.com/wikimedia/jquery.uls): For
  language switching (used by [Seablast I18n](https://github.com/WorkOfStan/seablast-i18n)).

### Browser component migration

Bump `SB_WEB_FORCE_ASSET_VERSION` when deploying the native scripts. Load the bridge before deferred
editor scripts. Pass DOM elements to `Overlay.create()` and `ButtonPanel.addCancelButton()`.
`ButtonPanel.element`, `Overlay.overlayDiv` and `Overlay.editedElement` now expose DOM elements
instead of jQuery collections. Remove `.get(0)` and use `querySelector()` or `querySelectorAll()`
for descendants. Applications still using jQuery can wrap these elements in their own scripts.

### ULS (Universal Language Selector jQuery library)

`BlueprintWeb.latte` includes optional i18n assets when
`I18nConstant::FLAG_SHOW_LANGUAGE_SELECTOR` is enabled. For core's vendored
[ULS tree](assets/uls/README.md), follow the
[asset maintenance rules](AGENTS.md#vendored-uls-assets).

## Notes

`APP_DIR` is the application directory (or the library directory when deployed directly).
Configuration key naming and merge behavior are covered under [Configuration](#configuration).

## Framework directory description

See the [repository map](AGENTS.md#repository-structure) and
[architecture overview](src/README.md).

## Testing

PHPUnit database tests require `conf/phinx.local.php`, normally with a `testing`
environment. Composer development dependencies include PHPUnit and Phinx.
Commands and focused regression entry points are in the
[maintainer guide](AGENTS.md#testing-and-local-development).

## Development notes

Blast uses the PHP CLI already required by Seablast. From the project root, run
`php blast.php --help` to list commands or `php blast.php` to run the setup workflow.
The same commands work on Linux, macOS, and Windows (PowerShell or CMD) without Bash.

<!-- TODO simplify this description in 0.3.x when only blast.php will remain -->

To migrate an application, copy `vendor/seablast/seablast/blast.php` next to the
application's `composer.json`. Replace `./blast.sh` with `php blast.php` in existing
commands and keep their arguments. After updating Seablast with Composer, run
`php blast.php self-update` to refresh the application copy.

Move custom `DEFAULT_PATHS` entries to the `directories` setting in
[`conf/blast.conf.php`](conf/blast.conf.php). Blast creates those directories when
missing and checks their URLs for public access. Review the packaged configuration's
base URL, paths, and Composer command before using it. Machine-specific overrides
go in `conf/blast.conf.local.php`, which Blast loads last.

Blast requires Phinx by default. For an application without migrations, set
`$config['use_phinx'] = false;` in the Blast configuration. This skips Phinx
configuration setup and both migration runs. Composer and PHPUnit still run as usual.

During the transition, an application with the deprecated `blast.sh` wrapper can run
`./blast.sh --help` once in Bash to copy the packaged launcher and any missing
configuration into place. The wrapper preserves existing configuration and passes
all arguments through to PHP.
