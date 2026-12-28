<?php

declare(strict_types=1);

namespace Seablast\Seablast\Tests;

use Latte\Engine;
use PHPUnit\Framework\TestCase;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;

class AdminUploadTemplateTest extends TestCase
{
    public function testUploadCellsRequireBothConfigurationAndEditAccess(): void
    {
        $config = new SeablastConfiguration();
        $config->setInt(SeablastConstant::SB_WEB_FORCE_ASSET_VERSION, 7)
            ->setString(SeablastConstant::SB_APP_ROOT_ABSOLUTE_URL, 'https://example.test/books')
            ->setString(SeablastConstant::APP_SELECTED_TABLE, 'records');
        $params = [
            'configuration' => $config, 'csrfToken' => 'token', 'menu' => [], 'content' => ['records'],
            'columns' => ['id', 'file', 'name'], 'editable' => ['file', 'name'], 'conditionDetails' => [],
            'insertable' => true,
            'table' => [
                ['id' => '9007199254740993', 'file' => '<img src=x>', 'name' => 'Sample'],
                ['id' => 2, 'file' => null, 'name' => 'Empty'],
            ],
        ];
        $engine = new Engine();
        $template = __DIR__ . '/../views/admin.latte';
        $ordinary = $engine->renderToString($template, $params);
        $this->assertStringNotContainsString('admin-upload.js', $ordinary);
        $this->assertStringContainsString('api/sb/poseidon/?t=records&key=file', $ordinary);
        $this->assertStringContainsString('type="text" data-column="file"', $ordinary);

        $params['uploadLimits'] = ['file' => 4096];
        $params['uploadFields'] = ['file' => 'image/*'];
        $html = $engine->renderToString($template, $params);
        $this->assertSame(2, substr_count($html, 'data-max-bytes="4096"'));
        $this->assertSame(1, substr_count($html, '/assets/scripts/admin-upload.js?v=7'));
        $this->assertSame(2, substr_count($html, 'type="file" accept="image/*"'));
        $this->assertStringContainsString('aria-label="Upload File for row 9007199254740993"', $html);
        $this->assertStringContainsString(
            'https://example.test/books/api/sb/table-upload?t=records&amp;key=file&amp;id=9007199254740993',
            $html
        );
        $this->assertStringContainsString('data-expected="null"', $html);
        $this->assertStringContainsString('class="admin-upload-value">&lt;img src=x&gt;</span>', $html);
        $this->assertStringNotContainsString('<img src=x>', $html);
        $this->assertStringNotContainsString('api/sb/poseidon/?t=records&key=file', $html);
        $this->assertStringNotContainsString('type="text" data-column="file"', $html);
        $this->assertStringContainsString('type="text" data-column="name"', $html);
        $this->assertStringContainsString('api/sb/poseidon/?t=records&key=name', $html);

        $params['editable'] = ['file'];
        $this->assertStringNotContainsString('class="add-row-button"', $engine->renderToString($template, $params));
        $params['editable'] = ['name'];
        $this->assertStringNotContainsString('data-upload-api=', $engine->renderToString($template, $params));
    }
}
