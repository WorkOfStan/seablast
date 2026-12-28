<?php

declare(strict_types=1);

use Seablast\Seablast\Admin\UploadLimits;
use Seablast\Seablast\Exceptions\InvalidRequestContextException;
use Seablast\Seablast\SeablastConstant;
use Seablast\Seablast\SeablastController;
use Seablast\Seablast\SeablastModel;
use Seablast\Seablast\SeablastRequestContext;
use Seablast\Seablast\SeablastSetup;
use Seablast\Seablast\SeablastView;
use Seablast\Seablast\Superglobals;
use Tracy\Debugger;

// Load Composer contents for the app if this library is called from within the app
require_once __DIR__ . '/defineAppDir.php';
require_once APP_DIR . '/vendor/autoload.php';

// PHP discards multipart bodies over post_max_size before this script runs, leaving $_POST and $_FILES empty.
// If PHP displays the warning, Tracy in development mode can throw on that output before the upload route runs.
// Check Content-Length here so we can return JSON 413 while headers are still available.
if (
    ($_SERVER['REQUEST_METHOD'] ?? null) === 'POST'
    && is_string($_SERVER['REQUEST_URI'] ?? null)
    && strpos($_SERVER['REQUEST_URI'], '/api/sb/table-upload') !== false
    && UploadLimits::oversizedPost($_SERVER)
) {
    $reference = UploadLimits::reference($_SERVER);
    error_log('admin_upload_size_rejected upload=' . $reference . ' reason=post_max_size');
    if (!headers_sent()) {
        http_response_code(413);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo '{"message":"The upload exceeds the server request size limit."}';
    }
    exit;
}

//Tracy is able to show Debug bar and Bluescreens for Ajax and redirected requests.
//You just have to start session before Tracy
Debugger::setSessionStorage(new Tracy\NativeSession());
// Configuration failures must never expose a development error page.
Debugger::enable(Debugger::PRODUCTION);
$setup = new SeablastSetup(); // combine configuration files into a valid configuration
// $setup contains the info for Debugger setup
Debugger::$logDirectory = $setup->getConfiguration()->getString(SeablastConstant::SB_LOG_DIRECTORY);

// Wrap _GET, _POST, _SESSION and _SERVER for sanitizing and testing
$superglobals = new Superglobals($_GET, $_POST, $_SERVER); // $_SESSION hasn't started, yet
$requestContext = null;
try {
    $requestContext = new SeablastRequestContext($setup->getConfiguration(), $superglobals->server);
} catch (InvalidRequestContextException $e) {
    // A rejected request has no verified context.
} finally {
    $setup->getConfiguration()->securityHeaders($requestContext)->apply();
}
if ($requestContext === null) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad Request';
    exit;
}
// development environment
Debugger::enable(
    $requestContext->isDebugAllowed() ? Debugger::DEVELOPMENT : Debugger::PRODUCTION,
    $setup->getConfiguration()->getString(SeablastConstant::SB_LOG_DIRECTORY)
);
$controller = new SeablastController($setup->getConfiguration(), $superglobals, $requestContext);
$superglobals->setSession($_SESSION ?? []); // as only now the session started
try {
    new SeablastView(new SeablastModel($controller, $superglobals));
} catch (\PDOException $e) {
    // Mark an existing PDO Tracy BarPanel without initializing an unrelated framework connection.
    if ($setup->getConfiguration()->pdoStatus()) {
        $setup->getConfiguration()->pdo()->indicateDatabaseError();
    }
    $setup->getConfiguration()->showSqlBarPanel();
    throw $e;
} catch (\Throwable $e) {
    // catches TypeError, Error, Exception // TODO remove try/catch in SeablastView and around $model if obsoleted
    // make sure that the database Tracy BarPanel is displayed
    $setup->getConfiguration()->showSqlBarPanel();
    throw $e;
}
