<?php

declare(strict_types=1);

namespace Seablast\Seablast\Tests;

use Latte\Engine;
use PHPUnit\Framework\TestCase;
use Seablast\Seablast\Admin\AdminModel;
use Seablast\Seablast\Admin\ApiTableRowUpdateModel;
use Seablast\Seablast\Admin\ApiTableUpdateModel;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;
use Seablast\Seablast\Superglobals;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Webmozart\Assert\Assert;

class AdminRowsTest extends TestCase
{
    /** @param mixed[] $fields */
    private function request(SeablastConfiguration $config, string $table, string $method, array $fields): int
    {
        $fields += ['csrfToken' => (new CsrfTokenManager())->getToken('sb_json')->getValue()];
        $json = json_encode($fields);
        Assert::string($json);
        $config->setString(SeablastConstant::JSON_INPUT, $json);
        $request = new Superglobals(['t' => $table], [], ['REQUEST_METHOD' => $method]);
        $model = new ApiTableRowUpdateModel($config, $request);
        $status = $model->knowledge()->httpCode;
        Assert::integer($status);
        return $status;
    }

    public function testControlsFollowPermissions(): void
    {
        $config = new SeablastConfiguration();
        $config->setInt(SeablastConstant::USER_ROLE_ID, 2)->setInt(SeablastConstant::SB_LOGGING_LEVEL, 0)
            ->setInt(SeablastConstant::SB_WEB_FORCE_ASSET_VERSION, 1)
            ->setString(SeablastConstant::SB_APP_ROOT_ABSOLUTE_URL, 'https://example.test/books')
            ->setArrayString(SeablastConstant::ADMIN_BOOLEAN_FIELDS, ['active', 'locked']);
        $model = new AdminModel($config, new Superglobals([], [], ['REQUEST_METHOD' => 'GET']));
        $this->assertFalse(property_exists($model->knowledge(), 'rowApi'));
        $config->setString(SeablastConstant::APP_SELECTED_TABLE, 'records');
        $params = [
            'configuration' => $config, 'csrfToken' => 'token', 'menu' => [], 'content' => ['records'],
            'columns' => ['id', 'active', 'locked'], 'editable' => ['active'], 'conditionDetails' => [],
            'table' => [
                ['id' => 1, 'active' => "\x01", 'locked' => null],
                ['id' => 2, 'active' => '0', 'locked' => '1'],
            ],
        ];
        $engine = new Engine();
        $template = __DIR__ . '/../views/admin.latte';
        foreach ([false, true] as $delete) {
            foreach ([false, true] as $insert) {
                $html = $engine->renderToString($template, $params + ['insertable' => $insert, 'deletable' => $delete]);
                $this->assertSame(1, substr_count($html, 'seablast-bridge.js'));
                $styles = 'https://example.test/books/vendor/seablast/seablast/assets/styles/';
                $this->assertStringContainsString($styles . 'admin.css?v=1', $html);
                $beforeAdmin = explode($styles . 'admin.css', $html, 2)[0];
                $this->assertStringContainsString($styles . 'seablast.css?v=1', $beforeAdmin);
                $this->assertStringContainsString('/vendor/seablast/seablast/assets/scripts/admin.js?v=1', $html);
                $this->assertSame((int) $insert, substr_count($html, 'class="add-row-button"'));
                $this->assertSame((int) $insert, preg_match(
                    '~<tr class="add-row">\s*<td class="fixed-column">\s*<button type="button" class="add-row-button"~',
                    $html
                ));
                $this->assertSame($delete, strpos($html, 'class="delete-row-button"') !== false);
                $this->assertSame(4, preg_match_all('~<label class="bool-toggle">\s*<input type="checkbox"~', $html));
                $this->assertStringContainsString('aria-label="Active" checked', $html);
                $this->assertStringContainsString('aria-label="Active">', $html);
                $this->assertStringContainsString('aria-label="Locked" data-null disabled', $html);
                $this->assertStringContainsString('aria-label="Locked" checked disabled', $html);
                $this->assertSame(
                    $insert || $delete,
                    strpos($html, 'data-row-api="https://example.test/books/api/sb/table-row?t=records"') !== false
                );
            }
        }

        $params['table'] = [];
        $params['insertable'] = true;
        $params['deletable'] = true;
        foreach ([['id', 'active'], ['active']] as $columns) {
            $params['columns'] = $columns;
            $params['editable'] = $columns;
            $html = $engine->renderToString($template, $params);
            $this->assertSame(1, substr_count($html, 'class="add-row-button"'));
            $this->assertStringContainsString(
                '<td colspan="' . (count($columns) + 1) . '"><button type="button" class="add-row-button">',
                $html
            );
            foreach ($columns as $column) {
                $this->assertStringContainsString('type="text" data-column="' . $column . '"', $html);
            }
        }
        $params['editable'] = [];
        $this->assertStringNotContainsString('class="add-row-button"', $engine->renderToString($template, $params));
    }

    public function testRowOperations(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__));
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $config = new SeablastConfiguration();
        $defaults = require __DIR__ . '/../conf/default.conf.php';
        Assert::isCallable($defaults);
        $defaults($config);
        $routes = $config->getArrayArrayString(SeablastConstant::APP_MAPPING);
        $this->assertSame([
            'code' => 't',
            'model' => '\Seablast\Seablast\Admin\ApiTableRowUpdateModel',
            'roleIds' => '1, 2',
        ], $routes['/api/sb/table-row']);
        $this->assertSame([
            'model' => '\Seablast\Seablast\Admin\ApiTableUploadModel',
            'roleIds' => '1, 2',
        ], $routes['/api/sb/table-upload']);
        foreach (['csrf', 'error', 'poseidon'] as $name) {
            $this->assertSame($routes['/api/sb/' . $name], $routes['/api/' . $name]);
        }
        $this->assertArrayNotHasKey('/api/table-row', $routes);
        $this->assertArrayNotHasKey('/api/table-upload', $routes);
        $table = 'adminrows_' . bin2hex(random_bytes(6));
        $view = SeablastConstant::ADMIN_TABLE_VIEW . SeablastConstant::USER_ROLE_EDITOR;
        $edit = SeablastConstant::ADMIN_TABLE_EDIT . SeablastConstant::USER_ROLE_EDITOR;
        $delete = SeablastConstant::ADMIN_TABLE_DELETE_ROW . SeablastConstant::USER_ROLE_ADMIN;
        $insert = SeablastConstant::ADMIN_TABLE_INSERT_ROW . SeablastConstant::USER_ROLE_EDITOR;
        $config->setString(SeablastConstant::SB_PHINX_ENVIRONMENT, 'testing')->setInt(SeablastConstant::USER_ROLE_ID, 2)
            ->setString(SeablastConstant::SB_APP_ROOT_ABSOLUTE_URL, 'https://example.test/books')
            ->setArrayArrayString($view, $table, ['id', 'private_field'])
            ->setArrayArrayString($edit, $table, ['color', 'order', 'enabled'])
            ->setArrayString($insert, [$table, 'unlisted'])->setArrayString($delete, [$table])
            ->setArrayString(SeablastConstant::ADMIN_COLOR_FIELDS, ['color']);
        $this->assertSame(403, $this->request($config, $table, 'POST', ['order' => 1]));
        $config->setArrayString($view, [$table]);
        $this->assertSame(405, $this->request($config, $table, 'PATCH', []));
        $this->assertSame(401, $this->request($config, $table, 'POST', ['csrfToken' => 'invalid']));
        $this->assertSame(403, $this->request($config, 'unlisted', 'POST', ['order' => 1]));
        $this->assertSame(403, $this->request($config, $table, 'DELETE', ['id' => 1]));
        $this->assertSame(403, $this->request($config, $table, 'POST', ['private_field' => 'no']));
        $this->assertFalse($config->pdoStatus());

        $physical = $config->dbmsTablePrefix() . $table;
        $pdo = $config->pdo();
        // The metadata query and inline updates use a separate mysqli connection.
        $pdo->queryStrict("CREATE TABLE `$physical` (id INT PRIMARY KEY AUTO_INCREMENT,"
            . " color VARCHAR(7) NOT NULL UNIQUE, `order` INT DEFAULT 3, enabled BIT(1), private_field VARCHAR(10))");
        try {
            $this->assertSame(400, $this->request($config, $table, 'POST', []));
            $this->assertSame(400, $this->request($config, $table, 'POST', ['order' => 1]));
            $this->assertSame(400, $this->request($config, $table, 'POST', ['color' => 'red']));
            $this->assertSame(400, $this->request($config, $table, 'POST', ['color' => '#AbCdEf', 'order' => '1.2']));
            $this->assertSame(200, $this->request($config, $table, 'POST', ['color' => '#AbCdEf', 'enabled' => '1']));
            $row = $pdo->queryStrict("SELECT * FROM `$physical`")->fetch(\PDO::FETCH_ASSOC);
            Assert::isArray($row);
            $this->assertSame('#abcdef', $row['color']);
            $this->assertContains($row['order'], [3, '3']);
            $this->assertContains($row['enabled'], [1, '1']);
            $this->assertNull($row['private_field']);
            $this->assertSame(409, $this->request($config, $table, 'POST', ['color' => '#abcdef']));
            $listing = new AdminModel($config, new Superglobals(['t' => $table], [], ['REQUEST_METHOD' => 'GET']));
            $this->assertTrue($listing->knowledge()->insertable);
            $this->assertSame(['enabled'], $config->getArrayString(SeablastConstant::ADMIN_BOOLEAN_FIELDS));
            $cell = new Superglobals(['t' => $table, 'key' => 'enabled', 'id' => $row['id']], [], [
                'REQUEST_METHOD' => 'POST',
            ]);
            foreach (['0' => 200, '2' => 400, '1' => 200] as $value => $expected) {
                $json = json_encode(['val' => (string) $value, 'csrfToken' => (new CsrfTokenManager())
                    ->getToken('sb_json')->getValue()]);
                Assert::string($json);
                $config->setString(SeablastConstant::JSON_INPUT, $json);
                $this->assertSame($expected, (new ApiTableUpdateModel($config, $cell))->knowledge()->httpCode);
                $stored = $pdo->queryStrict("SELECT enabled + 0 FROM `$physical`")->fetchColumn();
                $this->assertContains($stored, $value === 1 ? [1, '1'] : [0, '0']);
            }
            $config->setInt(SeablastConstant::USER_ROLE_ID, 3);
            $this->assertSame(403, $this->request($config, $table, 'DELETE', ['id' => $row['id']]));
            $config->setInt(SeablastConstant::USER_ROLE_ID, 1);
            $config->setArrayArrayString(
                SeablastConstant::ADMIN_TABLE_EDIT . SeablastConstant::USER_ROLE_ADMIN,
                $table,
                ['order']
            );
            $this->assertSame(403, $this->request($config, $table, 'POST', ['color' => '#010203']));
            foreach ([false, 0, '1x', [], '999999999999999999999999999'] as $badId) {
                $this->assertSame(400, $this->request($config, $table, 'DELETE', ['id' => $badId]));
            }
            $this->assertSame(200, $this->request($config, $table, 'DELETE', ['id' => $row['id']]));
            $this->assertSame(404, $this->request($config, $table, 'DELETE', ['id' => $row['id']]));
        } finally {
            $pdo->queryStrict("DROP TABLE `$physical`");
        }
    }
}
