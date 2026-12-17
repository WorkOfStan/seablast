<?php

declare(strict_types=1);

namespace Seablast\Seablast\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use Seablast\Seablast\Admin\AdminHelper;
use Seablast\Seablast\Admin\TableViewModel;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;
use Seablast\Seablast\SeablastMysqli;
use Seablast\Seablast\Superglobals;
use Webmozart\Assert\Assert;

class AdminTableLimitTest extends TestCase
{
    public function testDefaultMaximumRowsIs250(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__));
        }

        $configuration = new SeablastConfiguration();
        $defaults = require __DIR__ . '/../conf/default.conf.php';
        Assert::isCallable($defaults);
        $defaults($configuration);

        $this->assertSame(250, $configuration->getInt(SeablastConstant::ADMIN_TABLE_MAX_ROWS));
    }

    public function testQueryUsesConfiguredMaximumRows(): void
    {
        $configuration = $this->getMockBuilder(SeablastConfiguration::class)
            ->onlyMethods(['dbmsTablePrefix', 'mysqli'])->getMock();
        $configuration->method('dbmsTablePrefix')->willReturn('');
        $queries = [];
        $database = $this->getMockBuilder(SeablastMysqli::class)
            ->disableOriginalConstructor()->onlyMethods(['query'])->getMock();
        $database->method('query')->willReturnCallback(static function (string $query) use (&$queries) {
            $queries[] = $query;
            return false;
        });
        $configuration->method('mysqli')->willReturn($database);
        $configuration->setString(SeablastConstant::APP_SELECTED_TABLE, 'items');
        $configuration->setInt(SeablastConstant::SB_LOGGING_LEVEL, 0);
        $configuration->setInt(SeablastConstant::ADMIN_TABLE_MAX_ROWS, 37);

        $helper = $this->getMockBuilder(AdminHelper::class)->disableOriginalConstructor()->getMock();
        $helper->method('getAllowedColumns')->willReturn(['view' => ['id'], 'edit' => []]);
        $model = (new ReflectionClass(TableViewModel::class))->newInstanceWithoutConstructor();
        foreach ([
            'configuration' => $configuration,
            'superglobals' => new Superglobals([], [], []),
            'adminHelper' => $helper,
        ] as $property => $value) {
            $reflectionProperty = new ReflectionProperty(TableViewModel::class, $property);
            $reflectionProperty->setAccessible(true);
            $reflectionProperty->setValue($model, $value);
        }

        $model->knowledge();

        $this->assertContains('SELECT `id` FROM `items`  LIMIT 0,37', $queries);
    }
}
