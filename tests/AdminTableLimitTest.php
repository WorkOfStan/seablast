<?php

declare(strict_types=1);

namespace Seablast\Seablast\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Seablast\Seablast\Admin\TableViewModel;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;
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

    public function testRowLimitClauseUsesConfiguredMaximumRows(): void
    {
        $configuration = new SeablastConfiguration();
        $configuration->setInt(SeablastConstant::ADMIN_TABLE_MAX_ROWS, 37);

        $model = (new ReflectionClass(TableViewModel::class))->newInstanceWithoutConstructor();
        $configurationProperty = new ReflectionProperty(TableViewModel::class, 'configuration');
        $configurationProperty->setAccessible(true);
        $configurationProperty->setValue($model, $configuration);

        $rowLimitClause = new ReflectionMethod(TableViewModel::class, 'rowLimitClause');
        $rowLimitClause->setAccessible(true);
        $this->assertSame(' LIMIT 0,37', $rowLimitClause->invoke($model));
    }
}
