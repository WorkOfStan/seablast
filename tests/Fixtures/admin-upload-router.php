<?php

declare(strict_types=1);

namespace Seablast\Seablast\Tests\Fixtures;

use Seablast\Seablast\Admin\AdminUploadHandlerInterface;
use Seablast\Seablast\Admin\InvalidUploadException;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant as C;
use Seablast\Seablast\SeablastModelInterface;
use Seablast\Seablast\Superglobals;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Tracy\Debugger;
use Webmozart\Assert\Assert;

// Only serve the random test table chosen by the local test process, never an externally supplied table.
$table = get_cfg_var('admin_upload_table');
if (
    PHP_SAPI !== 'cli-server' || !is_string($table) || !preg_match('/^adminupload[a-f0-9]{24}$/D', $table)
    || ($_SERVER['HTTP_X_FIXTURE'] ?? null) !== $table
) {
    http_response_code(404);
    exit;
}

define('APP_DIR', dirname(__DIR__, 2));
require APP_DIR . '/vendor/autoload.php';

/** Simulate content inspection and server-side renaming without an external converter. */
final class SampleUpload implements AdminUploadHandlerInterface
{
    /** @var SeablastConfiguration */
    private $configuration;

    public function __construct(SeablastConfiguration $configuration)
    {
        $this->configuration = $configuration;
    }

    public function accept(): string
    {
        return '.txt';
    }

    public function discard(string $value): void
    {
        file_put_contents(session_save_path() . '/discarded', $value . "\n", FILE_APPEND);
    }

    public function maxBytes(): int
    {
        return 16;
    }

    public function store(string $temporaryPath, string $originalName): string
    {
        switch (file_get_contents($temporaryPath)) {
            case 'valid':
                return 'server-name.txt';
            case 'duplicate':
                return 'taken.txt';
            case 'race':
                // Simulate another administrator committing while the processor is busy.
                $table = $this->configuration->dbmsTablePrefix()
                    . $this->configuration->getString(C::APP_SELECTED_TABLE);
                $this->configuration->pdo()->queryStrict("UPDATE `$table` SET path='winner.txt' WHERE id=1");
                return 'loser.txt';
            case 'failure':
                throw new \RuntimeException('private processor details');
            default:
                throw new InvalidUploadException('Invalid content.');
        }
    }
}

$log = session_save_path();
Assert::string($log);
Debugger::$logDirectory = $log;
session_id($table);
session_start();
header('Content-Type: application/json');
Assert::string($_SERVER['REQUEST_URI']);
$route = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($route === '/token') {
    echo json_encode(['token' => (new CsrfTokenManager())->getToken('sb_json')->getValue()]);
    exit;
}

$config = new SeablastConfiguration();
$defaults = require APP_DIR . '/conf/default.conf.php';
Assert::isCallable($defaults);
$defaults($config);
$config->setString(C::SB_PHINX_ENVIRONMENT, 'testing')
    ->setInt(C::USER_ID, 1)
    ->setInt(C::USER_ROLE_ID, isset($_GET['wrongRole']) ? 3 : 2)
    ->setArrayString(C::ADMIN_TABLE_VIEW . C::USER_ROLE_EDITOR, isset($_GET['noView']) ? [] : [$table])
    ->setArrayString(C::ADMIN_TABLE_INSERT_ROW . C::USER_ROLE_EDITOR, [$table])
    ->setArrayArrayString(C::ADMIN_TABLE_VIEW . C::USER_ROLE_EDITOR, $table, ['id'])
    ->setArrayArrayString(C::ADMIN_TABLE_EDIT . C::USER_ROLE_EDITOR, $table, ['path', 'name'])
    ->setArrayArrayString(C::ADMIN_UPLOAD_FIELDS, $table, ['path' => SampleUpload::class]);
if (!isset($_GET['anonymous'])) {
    $config->flag->activate(C::FLAG_USER_IS_AUTHENTICATED);
}
if (isset($_GET['readOnly'])) {
    $config->setInt(C::USER_ROLE_ID, 1)
        ->setArrayArrayString(C::ADMIN_TABLE_EDIT . C::USER_ROLE_ADMIN, $table, ['name']);
}
Assert::string($route);
Assert::oneOf($route, ['/api/table-upload', '/api/table-row', '/api/poseidon']);
$mapping = $config->getArrayArrayString(C::APP_MAPPING)[$route];
Assert::same('1, 2', $mapping['roleIds']);
$model = new $mapping['model']($config, new Superglobals($_GET, $_POST, $_SERVER, $_SESSION));
Assert::isInstanceOf($model, SeablastModelInterface::class);
$result = $model->knowledge();
Assert::integer($result->httpCode);
http_response_code($result->httpCode);
echo json_encode($result->rest);
