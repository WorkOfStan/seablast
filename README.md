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

### Administration

Seablast provides an administration page at `/poseidon` by default. Use it to browse, filter, and sort database tables, and to edit permitted fields directly in the table.

By default, the page is available to administrators (role ID `1`) and editors (role ID `2`), using the same role IDs as Seablast Auth. Your application controls which tables each role can access and which columns it can view or edit. The configuration is declarative and role-driven.

Administrators inherit all editor table grants and can receive additional table grants.
For each table, Poseidon resolves the read-only (`VIEW`) and editable (`EDIT`) column lists independently.
Omit an administrator list to inherit the editor’s list. Supply a list to **replace the entire inherited
list** for that table and permission. An empty list (`[]`) clears that permission’s column list.

This replacement is intentional. It lets the two roles treat the same column differently.
For example, if editors have `VIEW = [id, published]` and `EDIT = [title]`, administrators can have
`VIEW = [id]` and `EDIT = [title, published]`. Override both lists when moving a column between them
so it appears only once. Include `title` in the administrator’s `EDIT` list to keep it editable.

#### Admin Table Configuration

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

Grant table access and define disjoint read-only (`VIEW`) and editable (`EDIT`)
column lists. Both lists are displayed; keep each column in only one list to avoid
duplicates. Table access is required even when column permissions exist.
Include the literal `id` column, normally in `VIEW`: row listing indices results by
`id`, and inline updates also require it. The column lists must remain disjoint
after editor inheritance and admin overrides have been resolved.

| Permission level      | Configuration method                                           | Meaning                      |
| --------------------- | -------------------------------------------------------------- | ---------------------------- |
| Role to tables        | `setArrayString(ADMIN_TABLE_VIEW . role, tables)`              | Tables the role may access   |
| Role to table columns | `setArrayArrayString(ADMIN_TABLE_VIEW . role, table, columns)` | Displayed, read-only columns |
| Role to table columns | `setArrayArrayString(ADMIN_TABLE_EDIT . role, table, columns)` | Displayed, editable columns  |

These use separate typed configuration stores even though `ADMIN_TABLE_VIEW . role`
appears in both table and column configuration. When adding a table in a later
configuration layer, use `addArrayString()` to preserve the existing table list;
the `setArrayString()` example below replaces that list.

```php
// Step 1 – Allow table access
$SBConfig->setArrayString(
    SeablastConstant::ADMIN_TABLE_VIEW . SeablastConstant::USER_ROLE_EDITOR,
    ['new_table']
);

// Step 2 – Define viewable columns
$SBConfig->setArrayArrayString(
    SeablastConstant::ADMIN_TABLE_VIEW . SeablastConstant::USER_ROLE_EDITOR,
    'new_table',
    ['id']
);

// Step 3 – Define editable columns
$SBConfig->setArrayArrayString(
    SeablastConstant::ADMIN_TABLE_EDIT . SeablastConstant::USER_ROLE_EDITOR,
    'new_table',
    ['name', 'active']
);
```

<a id="5-granting-insertdelete-row-permissions-on-a-table-to-a-role"></a>
<a id="syntax-3"></a>

`ADMIN_TABLE_INSERT_ROW` and `ADMIN_TABLE_DELETE_ROW` take role-suffixed table lists
via `setArrayString()`. The default `/api/sb/table-row` route serves roles 1 and 2.
Each grant enables its corresponding control. Insertion also requires an editable column.
The Insert button stays in the sticky `id` cell during horizontal scrolling. If `id` is editable
or absent from the displayed columns, the button appears below the inputs. Existing rows still require `id`.
When upgrading, review existing grants because they now enable writes without a separate route mapping.

```php
$SBConfig->addArrayString(SeablastConstant::ADMIN_TABLE_INSERT_ROW . SeablastConstant::USER_ROLE_EDITOR, ['new_table']);
$SBConfig->addArrayString(SeablastConstant::ADMIN_TABLE_DELETE_ROW . SeablastConstant::USER_ROLE_EDITOR, ['new_table']);
```

The endpoint requires table view access, the operation's table grant,
and an `sb_json` CSRF token. Use JSON and pass the table as `?t=table`.

- **POST** requires `csrfToken` and at least one editable, non-upload column. Fields outside that
  set return 403. The insert form omits empty inputs and preserves whitespace in nonempty inputs.
  Omit optional fields to use database defaults. API clients can send `""` or JSON `null` explicitly
  for columns that accept an empty string or SQL `NULL`.
- **DELETE** accepts `csrfToken` and a nonzero decimal integer `id` within PHP's integer range.
  The page asks for confirmation. Review foreign keys before granting this permission because
  the database applies cascading deletes. A missing row returns 404.

Before granting insert access, check all required columns, including those outside the edit grant.
A missing required value returns 400 even if the user cannot edit that column. See the
[special handling for upload fields](#uploads-in-admin-cells). Omit auto-increment and generated
columns. For example, supply `quantity` and `unit_price` and let the database assign `id` and compute
`total` as `quantity * unit_price`. Explicit values for database-managed columns are rejected.

Invalid integer or numeric input returns 400 even when the column has a default. Only `0` and `1`
are supported for `BIT(1)`. Configured colors follow the same rules as inline edits. For both
operations, database data errors (SQLSTATE class 22) return 400 and integrity constraint
conflicts (class 23) return 409.

The selected table is `?t=table`; filters repeat `condition[]=columnIndex|value`,
ordering uses `order=a0,d2`, and results are capped at 250 rows by default without
pagination. Set `SeablastConstant::ADMIN_TABLE_MAX_ROWS` to change the cap:

```php
$SBConfig->setInt(SeablastConstant::ADMIN_TABLE_MAX_ROWS, 500);
```

Inline updates use GET parameters `t`, `key`, `id` and JSON fields `csrfToken`, `val`.
Send `val` as a JSON string, including for numeric columns; non-color values are
trimmed and checked against supported SQL column types. Color validation occurs
before trimming, so whitespace around a color is rejected.
Updates target a literal `id` column using a nonzero integer-cast ID; arbitrary or
composite primary keys are unsupported. Some UI text is Czech<!-- TODO localization -->.

#### Administration menu and reports

Replace the ordered menu in application configuration. Paths start with a single slash and
resolve under the application root, including subdirectories. An empty map hides the menu.
The defaults link to user management and logout. Add any previously used /user-pages link explicitly.
Register each route separately and restrict access to its intended roles. Menu visibility grants no access.

~~~php
$SBConfig->setArrayString(SeablastConstant::ADMIN_MENU, [
    'Tables' => '/poseidon',
    'Totals' => '/totals?period=month',
]);
~~~

For a read-only report, map the application model to the admin template. Return the following
from its knowledge() method after authorizing the request. The presence of reportTitle selects
read-only mode. Columns select and order the displayed keys. Empty tables retain their headings.

~~~php
return (object) [
    'menu' => \Seablast\Seablast\Admin\AdminHelper::menu($this->configuration),
    'reportTitle' => 'Totals',
    'columns' => ['category', 'count'],
    'table' => [['category' => 'Books', 'count' => 12]],
];
~~~

AdminUserPagesModel and ADMIN_DROP_AUDIO_FIELDS are deprecated for removal in 0.3.0.
Move report queries and their access rules into your application and map upload handlers
directly through [ADMIN_UPLOAD_FIELDS](#uploads-in-admin-cells).

#### Automatically detected boolean fields

`SeablastConstant::ADMIN_BOOLEAN_FIELDS` exposes a `string[]` of automatically detected boolean-like
column names for the selected admin table. Detection checks the SQL column types and verifies that
stored values are limited to `0`, `1`, or `NULL`.

`AdminModel` sets this runtime metadata when a table is selected. The bundled template displays native
checkboxes centered in their cells. The column heading names each checkbox. Read-only fields are
disabled and SQL `NULL` appears as indeterminate. Changing an editable
checkbox sends `"0"` or `"1"` through the inline update API. A failed save restores the previous state.
Configured color fields retain their color editor.

#### Color editor for selected fields

Fields that use the color editor (instead of a textarea) also display the selected color as the background.

Configured `ADMIN_COLOR_FIELDS` accept only six-digit hexadecimal colors (`#rrggbb`).
Uppercase hexadecimal digits are accepted and stored in lowercase. Whitespace,
empty values, color names, and shorthand `#RGB` are rejected with HTTP 400.
Existing invalid values remain visible as escaped text without a background and
can be corrected with the color editor; no automatic data migration is performed.
Applications overriding `admin.latte` must adopt the validated, escaped rendering
and safe DOM construction for filter options from the bundled template.

This feature applies to all fields with the same name across all tables (field names MUST be unambiguous).

```php
        ->setArrayString(SeablastConstant::ADMIN_COLOR_FIELDS, [
            'color_main', // audios.color_main but also item.color_main which still makes sense
        ])
```

#### Uploads in admin cells

Poseidon uses one multipart request so the browser never needs to submit a filename in a second
write. The application validates and stores the file using its own tools. Seablast checks permissions
and saves the returned reference only if the cell still contains the expected value.

Register a handler for each upload-only column of an existing InnoDB table. Use exact schema names,
a unique integer `id` and a text column large enough for the returned reference. Grant table access
and `EDIT` separately. Poseidon grants apply to **every row** of the table. Use a separate application
endpoint for owner-specific permissions. See [upload security and recovery](SECURITY.md#admin-cell-uploads).

For example, to allow private text attachments on `articles.attachment`, set the following in the
application configuration. Each call to `setArrayArrayString()` replaces the entire upload map for
that table. This example expects an existing directory writable by the application. Prefer a
directory outside the web root. If you store files inside it, follow the
[private storage safeguards](SECURITY.md#admin-cell-uploads).

```php
$SBConfig->setString('App:attachmentDir', '/srv/example/private')
    ->setArrayArrayString(SeablastConstant::ADMIN_UPLOAD_FIELDS, 'articles', [
        'attachment' => \App\TextUpload::class,
    ]);
```

Implement [AdminUploadHandlerInterface](src/Admin/AdminUploadHandlerInterface.php) in your application.
For optional cleanup implement [AdminUploadCommitHandlerInterface](src/Admin/AdminUploadCommitHandlerInterface.php).
Seablast calls `afterCommit(?string $previous, string $saved)` on the same handler after a confirmed commit.
Exceptions produce a warning and the successful response still contains the saved value.

The constructor and `accept()` run when rendering the page. The endpoint creates a new instance for
each upload. This example accepts small UTF-8 notes and generates a new name for each one.

```php
namespace App;

use Seablast\Seablast\Admin\AdminUploadHandlerInterface;
use Seablast\Seablast\Admin\InvalidUploadException;
use Seablast\Seablast\SeablastConfiguration;

final class TextUpload implements AdminUploadHandlerInterface
{
    private $directory;
    private $pending;

    public function __construct(SeablastConfiguration $configuration)
    {
        $this->directory = $configuration->getString('App:attachmentDir') . '/';
    }

    public function accept(): string
    {
        return '.txt';
    }

    public function discard(string $value): void
    {
        if ($value !== $this->pending || !unlink($this->directory . $value)) {
            throw new \RuntimeException('Attachment cleanup failed.');
        }
        $this->pending = null;
    }

    public function maxBytes(): int
    {
        return 65536;
    }

    public function store(string $temporaryPath, string $originalName): string
    {
        $text = file_get_contents($temporaryPath);
        if ($text === false || $text === '' || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $text) !== 0) {
            throw new InvalidUploadException();
        }
        $name = bin2hex(random_bytes(16)) . '.txt';
        $file = fopen($this->directory . $name, 'xb');
        if ($file === false) {
            throw new \RuntimeException('Cannot create attachment.');
        }
        $this->pending = $name;
        try {
            try {
                if (fwrite($file, $text) !== strlen($text) || !fflush($file)) {
                    throw new \RuntimeException('Incomplete write.');
                }
            } finally {
                fclose($file);
            }
        } catch (\Throwable $error) {
            $this->discard($name);
            throw $error;
        }
        return $name;
    }
}
```

Create a row first, then drop or choose one file in the cell. The insert form omits upload fields.
Nullable columns and defaults work as usual. A required editable upload text column without a default
starts as `''`. Inserts still need at least one ordinary editable input. Both JSON write endpoints
reject client-supplied upload references. Leave these fields out of color and Boolean lists.

The bundled UI sends a same-origin multipart `POST /api/sb/table-upload?t=articles&key=attachment&id=42`
with `file`, `csrfToken` and `expected` (the displayed reference encoded as a JSON string or literal
`null`). Only the server updates the row. Custom admin templates must adopt the upload markup and
script in [admin.latte](views/admin.latte). Without a mapping, ordinary fields are unchanged.

The page stays open after an upload. On success, the cell displays the saved filename. If the upload
fails or the browser cannot confirm the result, the cell shows an error beside the previous value.
After a conflict (HTTP 409) or an unconfirmed upload, **refresh the page manually** to check the
current database value before retrying. The server may have saved the file before the connection dropped.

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
- [jQuery](https://jquery.com/) 3.7.1: As a JavaScript framework.
- [Universal Language Selector jQuery library](https://github.com/wikimedia/jquery.uls): For
  language switching (used by [Seablast I18n](https://github.com/WorkOfStan/seablast-i18n)).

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
