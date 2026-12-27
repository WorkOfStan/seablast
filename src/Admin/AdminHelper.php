<?php

declare(strict_types=1);

namespace Seablast\Seablast\Admin;

use Seablast\Seablast\Exceptions\DbmsException;
use Seablast\Seablast\Exceptions\SeablastConfigurationException;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;
use Seablast\Seablast\Superglobals;
use Tracy\Debugger;
use Webmozart\Assert\Assert;

/**
 * Helper methods for AdminModel, TableViewModel and ApiTableUpdateModel
 */
class AdminHelper
{
    use \Nette\SmartObject;

    /** @var array<string> */ // TODO since 8.1: public readonly
    public $allowedTables;
    /** @var SeablastConfiguration */
    private $configuration;
    /** @var Superglobals */
    private $superglobals;

    /**
     * @param SeablastConfiguration $configuration
     * @param Superglobals $superglobals
     */
    public function __construct(SeablastConfiguration $configuration, Superglobals $superglobals)
    {
        $this->configuration = $configuration;
        $this->superglobals = $superglobals;
    }

    /**
     * Returns array of pairs 'COLUMN_NAME' => 'DATA_TYPE'.
     *
     * @param string $tableName
     * @return array<string>
     */
    public function columnTypes(string $tableName): array
    {
        // Fetch column types
        $stmt = $this->configuration->mysqli()->prepareStrict(
            "SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()"
            . " AND TABLE_NAME = ?"
        );
        $tableNameParam = $this->configuration->dbmsTablePrefix() . $tableName;
        $stmt->bind_param('s', $tableNameParam);
        $stmt->execute();

        // Retrieve the result set as a mysqli_result object.
        $result = $stmt->get_result();
        if ($result === false) {
            throw new DbmsException('Stmt get_result failed');
        }

        $columnTypes = [];
        while ($row = $result->fetch_object()) {
            Assert::scalar($row->DATA_TYPE);
            Assert::string($row->COLUMN_NAME);
            $columnTypes[$row->COLUMN_NAME] = (string) $row->DATA_TYPE;
        }
        $result->free();
        $stmt->close();
        if ($this->configuration->getInt(SeablastConstant::SB_LOGGING_LEVEL) >= 5) { // Log as severity DEBUG
            Debugger::barDump($columnTypes, 'columnTypes');
        }
        return $columnTypes;
    }

    /**
     * Combine allowed columns for an admin according to their role.
     *
     * @return array<array<string>>
     */
    public function getAllowedColumns(): array
    {
        // todo if SeablastConstant::APP_SELECTED_TABLE not defined, try to get it and if not possible throw \Exception
        $cols = [];
        $permissions = ['view' => SeablastConstant::ADMIN_TABLE_VIEW, 'edit' => SeablastConstant::ADMIN_TABLE_EDIT];
        $roleSuffixes = $this->roleSuffixes();
        foreach ($permissions as $access => $permission) {
            foreach ($roleSuffixes as $suffix) {
                try {
                    $byTable = $this->configuration->getArrayArrayString($permission . $suffix);
                } catch (SeablastConfigurationException $missingColumnList) {
                    // A table grant can exist under the same key without a column list.
                    continue;
                }
                $table = $this->configuration->getString(SeablastConstant::APP_SELECTED_TABLE);
                if (isset($byTable[$table])) {
                    // Replace each list independently so a read-only editor column can be editable for admins.
                    $cols[$access] = $byTable[$table];
                }
            }
        }
        return $cols;
    }

    /**
     * Returns a list of tables that the current user can view, edit, or otherwise has permissions for.
     *
     * @param string $permission E.g. SeablastConstant::ADMIN_TABLE_VIEW, SeablastConstant::ADMIN_TABLE_DELETE_ROW
     * @return array<string>
     */
    public function getAllowedTables(string $permission): array
    {
        $tables = [];

        foreach ($this->roleSuffixes() as $suffix) {
            try {
                $tables = array_merge($tables, $this->configuration->getArrayString($permission . $suffix));
            } catch (SeablastConfigurationException $missingTableList) {
                // Column grants alone do not grant access to the table.
                continue;
            }
        }
        if ($this->configuration->getInt(SeablastConstant::SB_LOGGING_LEVEL) >= 5) { // Dump when severity DEBUG
            Debugger::barDump($tables, 'List of tables with permission: ' . $permission);
        }
        return $tables;
    }

    /**
     * Resolve the selected table's upload policy independently of grants. Registration never grants access.
     *
     * @return array<string, class-string<AdminUploadHandlerInterface>>
     */
    public function getUploadHandlers(): array
    {
        if (!$this->configuration->exists(SeablastConstant::ADMIN_UPLOAD_FIELDS)) {
            return [];
        }
        $table = $this->configuration->getString(SeablastConstant::APP_SELECTED_TABLE);
        $byTable = $this->configuration->getArrayArrayString(SeablastConstant::ADMIN_UPLOAD_FIELDS);
        $handlers = [];
        foreach ($byTable[$table] ?? [] as $field => $class) {
            if (
                !is_string($field) || $field === '' || strcasecmp($field, 'id') === 0
                || !is_subclass_of($class, AdminUploadHandlerInterface::class)
            ) {
                throw new SeablastConfigurationException('Invalid admin upload field or handler.');
            }
            $handlers[$field] = $class;
        }
        return $handlers;
    }

    /**
     * Build navigation for Poseidon and application reports. Routes enforce their own permissions.
     *
     * @return list<array{label: string, link: string}>
     */
    public static function menu(SeablastConfiguration $configuration): array
    {
        if (!$configuration->exists(SeablastConstant::ADMIN_MENU)) {
            return [];
        }
        $root = rtrim($configuration->getString(SeablastConstant::SB_APP_ROOT_ABSOLUTE_URL), '/');
        $menu = [];
        foreach ($configuration->getArrayString(SeablastConstant::ADMIN_MENU) as $label => $path) {
            if (
                trim((string) $label) === ''
                || !preg_match('~\A/(?!/)[^\\\\\x00-\x20\x7f]*\z~', $path)
                || preg_match('~/(?:\.|%2e){1,2}(?:/|$)~i', substr($path, 0, strcspn($path, '?#')))
            ) {
                throw new SeablastConfigurationException('Expected an admin menu label and application-relative path.');
            }
            $menu[] = ['label' => (string) $label, 'link' => $root . $path];
        }
        return $menu;
    }

    /**
     * Populates SeablastConstant::APP_SELECTED_TABLE by the allowed selected table.
     *
     * @return void
     */
    public function populateSelectedTable(): void
    {
        // Admin sees both Admin and Content tables; Content admin sees just the Content
        $this->allowedTables = $this->getAllowedTables(SeablastConstant::ADMIN_TABLE_VIEW);
        $selectedTable = $this->superglobals->get['t'] ?? null;

        // if there's a requested table and the user has access to it,
        // populate string SeablastConstant::APP_SELECTED_TABLE
        if (is_string($selectedTable) && in_array($selectedTable, $this->allowedTables, true)) {
            $this->configuration->setString(SeablastConstant::APP_SELECTED_TABLE, $selectedTable);
        }
    }

    /**
     * Quote one prefixed table or schema column name, doubling embedded backticks.
     * Callers must check permissions separately and bind data values as statement parameters.
     */
    public static function quoteIdentifier(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    /** @return string[] Editor permissions precede administrator overrides. */
    private function roleSuffixes(): array
    {
        // suffixes that are allowed for that USER_ROLE_ID
        $roleSuffixes = [
            1 => [
                SeablastConstant::USER_ROLE_EDITOR,
                SeablastConstant::USER_ROLE_ADMIN,
            ],
            2 => [
                SeablastConstant::USER_ROLE_EDITOR,
            ],
        ];
        return $roleSuffixes[$this->configuration->getInt(SeablastConstant::USER_ROLE_ID)] ?? [];
    }
}
