<?php

declare(strict_types=1);

namespace Seablast\Seablast\Tests;

use Latte\Engine;
use PHPUnit\Framework\TestCase;
use Seablast\Seablast\Admin\AdminHelper;
use Seablast\Seablast\Admin\AdminModel;
use Seablast\Seablast\Exceptions\SeablastConfigurationException;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant as C;
use Seablast\Seablast\Superglobals;

final class AdminReportTest extends TestCase
{
    public function testInvalidMenuTargetsAreRejected(): void
    {
        $config = new SeablastConfiguration();
        $config->setString(C::SB_APP_ROOT_ABSOLUTE_URL, 'https://example.test/books');
        foreach (['https://other.test', '//other.test', '/\\other.test', '/../other', '/%2e%2e/x'] as $target) {
            $config->setArrayString(C::ADMIN_MENU, ['Open' => $target]);
            try {
                AdminHelper::menu($config);
                self::fail('Expected invalid menu path to be rejected.');
            } catch (SeablastConfigurationException $error) {
                self::assertStringContainsString('admin menu', $error->getMessage());
            }
        }
    }

    public function testSharedMenuAndReadOnlyReport(): void
    {
        $config = new SeablastConfiguration();
        $config->setInt(C::USER_ROLE_ID, 2)->setInt(C::SB_LOGGING_LEVEL, 0)
            ->setInt(C::SB_WEB_FORCE_ASSET_VERSION, 1)
            ->setString(C::SB_APP_ROOT_ABSOLUTE_URL, 'https://example.test/books/');
        self::assertSame([], AdminHelper::menu($config));
        $config->setArrayString(C::ADMIN_MENU, ['<Report>' => '/report', 'Tables' => '/poseidon?t=items&id=1']);
        $model = new AdminModel($config, new Superglobals([], [], ['REQUEST_METHOD' => 'GET']));
        $menu = AdminHelper::menu($config);
        self::assertSame($menu, $model->knowledge()->menu);
        self::assertSame('https://example.test/books/poseidon?t=items&id=1', $menu[1]['link']);
        $params = [
            'configuration' => $config, 'csrfToken' => 'token', 'menu' => $menu,
            'reportTitle' => '<Totals>', 'columns' => ['name'], 'table' => [],
            'editable' => ['name'], 'insertable' => true, 'deletable' => true, 'uploadFields' => ['name' => '*'],
        ];
        $engine = new Engine();
        $template = __DIR__ . '/../views/admin.latte';
        $empty = $engine->renderToString($template, $params);
        self::assertStringContainsString('&lt;Totals&gt;', $empty);
        self::assertStringContainsString('&lt;Report&gt;', $empty);
        self::assertStringContainsString('Name</th>', $empty);
        $params['table'] = [['name' => '<script>bad</script>', 'extra' => 'private-column']];
        $html = $engine->renderToString($template, $params);
        self::assertStringContainsString('&lt;script&gt;bad&lt;/script&gt;', $html);
        foreach (['private-column', 'data-api=', 'data-row-api', 'admin-upload.js', 'admin.js?', 'class="table-order"',
            'id="condition-container"', '<aside>', 'class="delete-row-button"', 'class="add-row-button"'] as $marker) {
            self::assertStringNotContainsString($marker, $html);
        }
    }
}
