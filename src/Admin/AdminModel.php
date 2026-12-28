<?php

declare(strict_types=1);

namespace Seablast\Seablast\Admin;

use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;
use Seablast\Seablast\SeablastModelInterface;
use Seablast\Seablast\Superglobals;
use stdClass;
use Webmozart\Assert\Assert;

/**
 * Retrieve items from database
 */
class AdminModel implements SeablastModelInterface
{
    use \Nette\SmartObject;

    /** @var AdminHelper */
    private $adminHelper;
    /** @var SeablastConfiguration */
    private $configuration;
    /** @var Superglobals */
    private $superglobals;
    /** @var TableViewModel|null */
    private $tableContent = null;

    /**
     * @param SeablastConfiguration $configuration
     * @param Superglobals $superglobals
     */
    public function __construct(SeablastConfiguration $configuration, Superglobals $superglobals)
    {
        $this->configuration = $configuration;
        $this->superglobals = $superglobals;
        $this->adminHelper = new AdminHelper($this->configuration, $this->superglobals);
        $this->adminHelper->populateSelectedTable();
        if ($this->configuration->exists(SeablastConstant::APP_SELECTED_TABLE)) {
            $this->tableContent = new TableViewModel($this->configuration, $this->superglobals);
        }
    }

    /**
     * Collection of items to be displayed.
     *
     * @return stdClass
     * @throw \Exception if unimplemented HTTP method call
     */
    public function knowledge(): stdClass
    {
        if ($this->superglobals->server['REQUEST_METHOD'] === 'GET') {
            $uploadFields = [];
            $uploadLimits = [];
            if (is_null($this->tableContent)) {
                $table = [];
                $columns = [];
                $conditionDetails = [];
                $editable = [];
                $deletable = false;
                $insertable = false;
            } else {
                $knowledge = (array) $this->tableContent->knowledge();
                $table = $knowledge['table'];
                $columns = $knowledge['columns'];
                $editable = $knowledge['editable'];
                Assert::isArray($editable);
                foreach ($this->adminHelper->getUploadHandlers() as $field => $class) {
                    if (in_array($field, $editable, true)) {
                        $handler = new $class($this->configuration);
                        $uploadFields[$field] = $handler->accept();
                        $uploadLimits[$field] = UploadLimits::fileBytes(
                            $handler->maxBytes(),
                            (string) ini_get('upload_max_filesize'),
                            (string) ini_get('post_max_size')
                        );
                    }
                }
                $conditionDetails = $knowledge['conditionDetails'];
                $deletable = in_array(
                    $this->configuration->getString(SeablastConstant::APP_SELECTED_TABLE),
                    $this->adminHelper->getAllowedTables(SeablastConstant::ADMIN_TABLE_DELETE_ROW)
                );
                $insertable = in_array(
                    $this->configuration->getString(SeablastConstant::APP_SELECTED_TABLE),
                    $this->adminHelper->getAllowedTables(SeablastConstant::ADMIN_TABLE_INSERT_ROW)
                );
                Assert::isArray($knowledge['booleanLike']);
                Assert::allString($knowledge['booleanLike']);
                // TableViewModel produces it, admin.latte consumes it
                $this->configuration->setArrayString(SeablastConstant::ADMIN_BOOLEAN_FIELDS, $knowledge['booleanLike']);
            }

            return (object) [
                    //['label' => 'Content', 'link' => 'content'],
                    'menu' => AdminHelper::menu($this->configuration),
                    'content' => $this->adminHelper->allowedTables,
                    'columns' => $columns,
                    'editable' => $editable,
                    'conditionDetails' => $conditionDetails,
                    'table' => $table,
                    'deletable' => $deletable,
                    'insertable' => $insertable,
                    'uploadFields' => $uploadFields,
                    'uploadLimits' => $uploadLimits,
            ];
        }
        // TODO return 405 instead
        throw new \Exception(
            'Wrong HTTP method request: ' . (string) print_r($this->superglobals->server['REQUEST_METHOD'], true)
        );
    }
}
