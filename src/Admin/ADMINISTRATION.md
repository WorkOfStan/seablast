# Poseidon administration

<a id="administration"></a>

Use the bundled administration page at `/poseidon` to browse, filter and sort database tables
and edit permitted fields. The [default routes](../../conf/default.conf.php) allow administrators
(role ID `1`) and editors (role ID `2`), using the same role IDs as Seablast Auth.

- [Table and column permissions](#admin-table-configuration)
- [Inserting and deleting rows](#inserting-and-deleting-rows)
- [Filtering, sorting and inline updates](#filtering-sorting-and-inline-updates)
- [Menus and read-only reports](#administration-menu-and-reports)
- [Boolean fields](#automatically-detected-boolean-fields), [colors](#color-editor-for-selected-fields)
  and [uploads](#uploads-in-admin-cells)

## Admin Table Configuration

Configure table and column access by role in your [application configuration](../../README.md#configuration).
The examples use `Seablast\Seablast\SeablastConstant`.

Administrators inherit all editor table grants and can receive additional table grants.
For each table, Poseidon resolves the read-only (`VIEW`) and editable (`EDIT`) column lists independently.
Omit an administrator list to inherit the editor’s list. Supply a list to **replace the entire inherited
list** for that table and permission. An empty list (`[]`) clears that permission’s column list.

This replacement is intentional. It lets the two roles treat the same column differently.
For example, if editors have `VIEW = [id, published]` and `EDIT = [title]`, administrators can have
`VIEW = [id]` and `EDIT = [title, published]`. Override both lists when moving a column between them
so it appears only once. Include `title` in the administrator’s `EDIT` list to keep it editable.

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
Include the literal `id` column, normally in `VIEW`: the row listing indices results by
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

## Inserting and deleting rows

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

## Filtering, sorting and inline updates

The selected table is `?t=table`; filters repeat `condition[]=columnIndex|value`,
ordering uses `order=a0,d2`, and results are capped at 250 rows by default without
pagination. Set `SeablastConstant::ADMIN_TABLE_MAX_ROWS` to change the cap:

```php
$SBConfig->setInt(SeablastConstant::ADMIN_TABLE_MAX_ROWS, 500);
```

Inline updates use `POST /api/sb/poseidon` with query parameters `t`, `key` and `id`
and JSON fields `csrfToken` and `val`.
Send `val` as a JSON string, including for numeric columns; non-color values are
trimmed and checked against supported SQL column types. Color validation occurs
before trimming, so whitespace around a color is rejected.
Updates target a literal `id` column using a nonzero integer-cast ID; arbitrary or
composite primary keys are unsupported. Some UI text is Czech<!-- TODO localization -->.

## Administration menu and reports

Replace the ordered menu in application configuration. Paths start with a single slash and
resolve under the application root, including subdirectories. An empty map hides the menu.
The defaults link to user management and logout. Add any previously used `/user-pages` link explicitly.
Register each route separately and restrict access to its intended roles. Menu visibility grants no access.

```php
$SBConfig->setArrayString(SeablastConstant::ADMIN_MENU, [
    'Tables' => '/poseidon',
    'Totals' => '/totals?period=month',
]);
```

For a read-only report, map the application model to the admin template. Return the following
from its `knowledge()` method after authorizing the request. The presence of `reportTitle` selects
read-only mode. Columns select and order the displayed keys. Empty tables retain their headings.

```php
return (object) [
    'menu' => \Seablast\Seablast\Admin\AdminHelper::menu($this->configuration),
    'reportTitle' => 'Totals',
    'columns' => ['category', 'count'],
    'table' => [['category' => 'Books', 'count' => 12]],
];
```

`AdminUserPagesModel` and `ADMIN_DROP_AUDIO_FIELDS` are deprecated for removal in 0.3.0.
Move report queries and their access rules into your application and map upload handlers
directly through [ADMIN_UPLOAD_FIELDS](#uploads-in-admin-cells).

## Automatically detected boolean fields

`SeablastConstant::ADMIN_BOOLEAN_FIELDS` exposes a `string[]` of automatically detected boolean-like
column names for the selected admin table. Detection checks the SQL column types and verifies that
stored values are limited to `0`, `1`, or `NULL`.

`AdminModel` sets this runtime metadata when a table is selected. The bundled template displays native
checkboxes centered in their cells. The column heading names each checkbox. Read-only fields are
disabled and SQL `NULL` appears as indeterminate. Changing an editable
checkbox sends `"0"` or `"1"` through the inline update API. A failed save restores the previous state.
Configured color fields retain their color editor.

## Color editor for selected fields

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
$SBConfig->setArrayString(SeablastConstant::ADMIN_COLOR_FIELDS, [
    'color_main', // Applies to both audios.color_main and item.color_main.
]);
```

## Uploads in admin cells

Poseidon uses one multipart request so the browser never needs to submit a filename in a second
write. The application validates and stores the file using its own tools. Seablast checks permissions
and saves the returned reference only if the cell still contains the expected value.

Register a handler for each upload-only column of an existing InnoDB table. Use exact schema names,
a unique integer `id` and a text column large enough for the returned reference. Grant table access
and `EDIT` separately. Poseidon grants apply to **every row** of the table. Use a separate application
endpoint for owner-specific permissions. See [upload security and recovery](../../SECURITY.md#admin-cell-uploads).

For example, to allow private text attachments on `articles.attachment`, set the following in the
application configuration. Each call to `setArrayArrayString()` replaces the entire upload map for
that table. This example expects an existing directory writable by the application. Prefer a
directory outside the web root. If you store files inside it, follow the
[private storage safeguards](../../SECURITY.md#admin-cell-uploads).

```php
$SBConfig->setString('App:attachmentDir', '/srv/example/private')
    ->setArrayArrayString(SeablastConstant::ADMIN_UPLOAD_FIELDS, 'articles', [
        'attachment' => \App\TextUpload::class,
    ]);
```

Implement [AdminUploadHandlerInterface](AdminUploadHandlerInterface.php) in your application.
For optional cleanup implement [AdminUploadCommitHandlerInterface](AdminUploadCommitHandlerInterface.php).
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
script in [admin.latte](../../views/admin.latte). Without a mapping, ordinary fields are unchanged.

The picker checks the field limit and effective PHP upload and POST limits before sending.
It reserves 4 KiB of the POST budget for multipart overhead. Server checks still apply.
Set display_errors=Off and log_errors=On in the web PHP configuration so POST startup warnings
cannot send headers before the early HTTP 413 response. Proxy limits may be lower.

Each attempt sends an optional X-Upload-Id (32 lowercase hex digits). Search for that reference
in the browser console, client_error records and server logs. The early POST limit rejection uses
the PHP error log. DEBUG tracks receipt and processing, INFO admin_upload_committed confirms the
database commit, and WARNING distinguishes conflicts before and after processing. An absent
client report can indicate a lost connection. Keep response bodies and filenames out of logs.

The page stays open after an upload. On success, the cell displays the saved filename. If the upload
fails or the browser cannot confirm the result, the cell shows an error beside the previous value.
After a conflict (HTTP 409) or an unconfirmed upload, **refresh the page manually** to check the
current database value before retrying. The server may have saved the file before the connection dropped.
