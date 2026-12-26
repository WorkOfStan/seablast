<?php

declare(strict_types=1);

namespace Seablast\Seablast\Admin;

use PDO;
use PDOException;
use Seablast\Seablast\Apis\GenericRestApiJsonModel;
use Seablast\Seablast\SeablastConstant;
use stdClass;
use Webmozart\Assert\Assert;

/** Default Poseidon endpoint for inserting and deleting rows of a permitted table. */
class ApiTableRowUpdateModel extends GenericRestApiJsonModel
{
    /**
     * Allow POST and DELETE before the parent reads the JSON body.
     * Return false after setting HTTP 405 for a missing or unsupported method.
     */
    protected function beforeInput(): bool
    {
        if (!in_array($this->superglobals->server['REQUEST_METHOD'] ?? null, ['POST', 'DELETE'], true)) {
            $this->rejectInput(405, 'Method not allowed.');
            return false;
        }
        return true;
    }

    /**
     * Delete one row by its literal id, binding a nonzero decimal integer within PHP's integer range.
     * Foreign keys may cascade the deletion or raise a constraint conflict handled by knowledge().
     *
     * @param string $table Authorized table name without the database prefix.
     * @return stdClass HTTP 400 for an invalid ID, 404 for a missing row or 200 on success.
     */
    private function deleteRow(string $table): stdClass
    {
        $id = $this->data->id ?? null;
        if (
            !(is_int($id) || is_string($id)) || preg_match('/\A-?[1-9][0-9]*\z/', (string) $id) !== 1
            || filter_var($id, FILTER_VALIDATE_INT) === false
        ) {
            return self::response(400, 'A nonzero integer id is required.');
        }
        $quotedTable = AdminHelper::quoteIdentifier($this->configuration->dbmsTablePrefix() . $table);
        $statement = $this->configuration->pdo()->prepareStrict("DELETE FROM $quotedTable WHERE `id` = ? LIMIT 1");
        $statement->bindValue(1, (int) $id, PDO::PARAM_INT);
        $statement->execute();
        return $statement->rowCount() === 0
            ? self::response(404, 'Row not found.') : self::response(200, 'Row deleted.');
    }

    /**
     * Check the SHOW COLUMNS row before reading its fields. A null Default is valid metadata.
     *
     * @param mixed $column
     * @phpstan-assert-if-true array{Field: mixed, Type: mixed, Null: mixed, Default: mixed, Extra: mixed} $column
     */
    private function hasColumnMetadata($column): bool
    {
        if (!is_array($column)) {
            return false;
        }
        foreach (['Field', 'Type', 'Null', 'Default', 'Extra'] as $requiredKey) {
            if (!array_key_exists($requiredKey, $column)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Disable parent input diagnostics to keep submitted row values out of request dumps.
     */
    protected function inputDiagnosticsEnabled(): bool
    {
        return false;
    }

    /**
     * Validate submitted fields against the edit grant and SHOW COLUMNS metadata before binding values.
     * Omitted optional fields use database defaults. Explicit null requires a nullable, non-color field.
     * Leave auto-increment and generated columns to the database and reject explicit values for them.
     *
     * @param string $table Authorized table name without the database prefix.
     * @param string[] $editable Columns this role may supply for the selected table.
     * @param string[] $uploads Upload-only columns receive references exclusively from the upload endpoint.
     * @return stdClass Validation error or HTTP 200 with the last insert ID in the message.
     */
    private function insertRow(string $table, array $editable, array $uploads): stdClass
    {
        $fields = get_object_vars($this->data);
        unset($fields['csrfToken']);
        $insertable = array_diff($editable, $uploads);
        if (!$insertable || array_diff(array_keys($fields), $insertable)) {
            return self::response(403, 'Only editable columns may be supplied.');
        }
        if (!$fields) {
            return self::response(400, 'Supply at least one editable column.');
        }
        $colors = $this->configuration->exists(SeablastConstant::ADMIN_COLOR_FIELDS)
            ? $this->configuration->getArrayString(SeablastConstant::ADMIN_COLOR_FIELDS) : [];
        $quotedTable = AdminHelper::quoteIdentifier($this->configuration->dbmsTablePrefix() . $table);
        $pdo = $this->configuration->pdo();
        $columns = $pdo->queryStrict("SHOW COLUMNS FROM $quotedTable");
        $names = [];
        $values = [];
        while ($column = $columns->fetch(PDO::FETCH_ASSOC)) {
            if (!$this->hasColumnMetadata($column)) {
                return self::response(500, 'Incomplete column metadata.');
            }
            $name = $column['Field'];
            Assert::string($name);
            Assert::string($column['Extra']);
            $generated = preg_match('/auto_increment|(?:virtual|stored|persistent) generated/i', $column['Extra']);
            if (!array_key_exists($name, $fields)) {
                if ($generated || $column['Null'] !== 'NO' || $column['Default'] !== null) {
                    continue;
                }
                // Required upload references start empty. The upload needs an existing row ID.
                Assert::string($column['Type']);
                if (
                    !in_array($name, $uploads, true) || !in_array($name, $editable, true)
                    || !preg_match('/^(?:(?:var)?char|(?:tiny|medium|long)?text)\b/i', $column['Type'])
                ) {
                    return self::response(400, 'A required column is missing.');
                }
                $fields[$name] = '';
            }
            $value = $fields[$name];
            if ($generated || !(is_string($value) || is_int($value) || $value === null)) {
                return self::response(400, 'Invalid column value.');
            }
            if (in_array($name, $colors, true)) {
                $value = AdminColor::normalize($value);
                if ($value === null) {
                    return self::response(400, 'Color must use the #rrggbb format.');
                }
            }
            if ($value === null && $column['Null'] !== 'YES') {
                return self::response(400, 'Column requires a value.');
            }
            if ($value !== null) {
                Assert::string($column['Type']);
                $type = strtolower($column['Type']);
                if (
                    preg_match('/^(tinyint|smallint|mediumint|int|bigint)\b/', $type)
                    && preg_match('/\A-?[0-9]+\z/', (string) $value) !== 1
                ) {
                    return self::response(400, 'An integer column requires a decimal integer.');
                }
                if (preg_match('/^(decimal|float|double)\b/', $type) && !is_numeric($value)) {
                    return self::response(400, 'A numeric column requires a number.');
                }
                if (strpos($type, 'bit(') === 0) {
                    if ($type !== 'bit(1)' || !in_array((string) $value, ['0', '1'], true)) {
                        return self::response(400, 'Only single-bit values 0 and 1 are supported.');
                    }
                    $value = (int) $value;
                }
            }
            $names[] = AdminHelper::quoteIdentifier($name);
            $values[] = $value;
        }
        if (count($names) !== count($fields)) {
            return self::response(400, 'Unknown column.');
        }
        $placeholders = implode(', ', array_fill(0, count($names), '?'));
        $sql = "INSERT INTO $quotedTable (" . implode(', ', $names) . ") VALUES ($placeholders)";
        $statement = $pdo->prepareStrict($sql);
        foreach ($values as $index => $value) {
            $type = $value === null ? PDO::PARAM_NULL : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            $statement->bindValue($index + 1, $value, $type);
        }
        $statement->execute();
        return self::response(200, 'Row inserted: ' . $pdo->lastInsertId());
    }

    /**
     * Preserve JSON and CSRF failures, then require role 1 or 2, table visibility and the operation grant.
     * Dispatch POST to insertRow() and DELETE to deleteRow() for the table selected by query parameter t.
     *
     * @return stdClass API response with httpCode and rest.message, including 409 for integrity conflicts
     *                  and 400 for SQL data exceptions.
     * @throws PDOException For database failures outside SQLSTATE classes 22 and 23 during the write operation.
     */
    public function knowledge(): stdClass
    {
        $result = parent::knowledge();
        if ($result->httpCode >= 400) {
            return $result;
        }
        $table = $this->superglobals->get['t'] ?? null;
        if (
            !is_string($table) || !$this->configuration->exists(SeablastConstant::USER_ROLE_ID)
            || !in_array($this->configuration->getInt(SeablastConstant::USER_ROLE_ID), [1, 2], true)
        ) {
            return self::response(403, 'Table unavailable.');
        }
        $helper = new AdminHelper($this->configuration, $this->superglobals);
        $helper->populateSelectedTable();
        $delete = $this->superglobals->server['REQUEST_METHOD'] === 'DELETE';
        $permission = $delete ? SeablastConstant::ADMIN_TABLE_DELETE_ROW : SeablastConstant::ADMIN_TABLE_INSERT_ROW;
        if (
            !in_array($table, $helper->allowedTables, true)
            || !in_array($table, $helper->getAllowedTables($permission), true)
        ) {
            return self::response(403, 'Table unavailable.');
        }
        try {
            return $delete ? $this->deleteRow($table)
                : $this->insertRow(
                    $table,
                    $helper->getAllowedColumns()['edit'] ?? [],
                    array_keys($helper->getUploadHandlers())
                );
        } catch (PDOException $error) {
            $sqlState = (string) $error->getCode();
            if (strpos($sqlState, '23') === 0) {
                return self::response(409, 'The operation conflicts with a database constraint.');
            }
            if (strpos($sqlState, '22') === 0) {
                return self::response(400, 'A value does not fit its column.');
            }
            throw $error;
        }
    }
}
