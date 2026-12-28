<?php

declare(strict_types=1);

namespace Seablast\Seablast\Admin;

use PDO;
use RuntimeException;
use Seablast\Seablast\Apis\GenericRestApiJsonModel;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant;
use Seablast\Seablast\SeablastModelInterface;
use Seablast\Seablast\Superglobals;
use stdClass;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

/** Multipart POST for one upload-only cell. PHP already parsed the body before routing. */
final class ApiTableUploadModel implements SeablastModelInterface
{
    /** @var SeablastConfiguration */
    private $configuration;
    /** @var string Fixed diagnostic text only. Never include request values or exception messages. */
    private $failureReason = 'Upload setup failed.';
    /** @var int */
    private $fileBytes = 0;
    /** @var string */
    private $reference;
    /** @var float */
    private $started;
    /** @var Superglobals */
    private $superglobals;

    public function __construct(SeablastConfiguration $configuration, Superglobals $superglobals)
    {
        $this->configuration = $configuration;
        $this->superglobals = $superglobals;
        $this->started = microtime(true);
        $this->reference = UploadLimits::reference($superglobals->server);
    }

    /** Never reflect processor, filesystem or database diagnostics to the client. */
    public function knowledge(): stdClass
    {
        try {
            return $this->upload();
        } catch (InvalidUploadException $error) {
            $this->log('admin_upload_failed', ILogger::WARNING, 'invalid or unsupported content.');
            return GenericRestApiJsonModel::response(422, 'The file content is invalid or unsupported.');
        } catch (Throwable $error) {
            $this->log('admin_upload_failed', ILogger::ERROR, $this->failureReason);
            return GenericRestApiJsonModel::response(500, 'Could not save the upload. Refresh before retrying.');
        }
    }

    private function log(string $event, string $level, string $reason = ''): void
    {
        $get = $this->superglobals->get;
        /** @param mixed $value */
        $identifier = static function ($value): string {
            return is_string($value) && preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $value) === 1 ? $value : '-';
        };
        $id = $get['id'] ?? null;
        $row = is_string($id) && preg_match('/^-?[0-9]{1,20}$/D', $id) === 1 ? $id : '-';
        $message = sprintf(
            '%s upload=%s table=%s field=%s row=%s bytes=%d elapsed_ms=%d %s',
            $event,
            $this->reference,
            $identifier($get['t'] ?? null),
            $identifier($get['key'] ?? null),
            $row,
            $this->fileBytes,
            (microtime(true) - $this->started) * 1000,
            $reason
        );
        try {
            Debugger::log($message, $level);
        } catch (Throwable $error) {
            // Diagnostics must never alter the outcome of an upload.
            error_log($message);
        }
    }

    /**
     * Process outside the transaction, then atomically replace only the value displayed to the uploader.
     * A failed or ambiguous commit must never cause deletion of a possibly published file.
     */
    private function persist(
        AdminUploadHandlerInterface $handler,
        string $path,
        string $name,
        string $table,
        string $field,
        int $id,
        ?string $expected
    ): stdClass {
        $this->failureReason = 'Database or target row check failed.';
        $pdo = $this->configuration->pdo();
        $physical = $this->configuration->dbmsTablePrefix() . $table;
        $engine = $pdo->prepareStrict(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $engine->execute([$physical]);
        if ($engine->fetchColumn() !== 'InnoDB' || $pdo->inTransaction()) {
            throw new RuntimeException('An independent InnoDB transaction is required.');
        }

        $target = AdminHelper::quoteIdentifier($physical);
        $column = AdminHelper::quoteIdentifier($field);
        $read = $pdo->prepareStrict("SELECT $column FROM $target WHERE `id` = ?");
        // String parameters can round adjacent BIGINT IDs to the same floating-point value in MySQL.
        $read->bindValue(1, $id, PDO::PARAM_INT);
        $read->execute();
        $current = $read->fetchColumn();
        if ($current === false) {
            return GenericRestApiJsonModel::response(404, 'Row not found.');
        }
        if ($current !== $expected) {
            $this->log('admin_upload_conflict_before_processing', ILogger::WARNING);
            return GenericRestApiJsonModel::response(409, 'The cell has changed. Refresh before retrying.');
        }

        $this->failureReason = 'Application file processing or storage failed.';
        $this->log('admin_upload_processing_started', ILogger::DEBUG);
        $value = $handler->store($path, $name);
        $this->log('admin_upload_processing_finished', ILogger::DEBUG);
        $this->failureReason = 'Invalid file reference returned by the upload handler.';
        $discard = true;
        try {
            if ($value === '' || $value === $expected || preg_match('/[\x00-\x1f\x7f]/u', $value) !== 0) {
                throw new RuntimeException('Expected a new printable file reference.');
            }
            $this->failureReason = 'Database update failed.';
            if (!$pdo->beginTransaction()) {
                throw new RuntimeException('Cannot start upload transaction.');
            }
            // Binary and null-safe comparison also detects a competing upload during processing.
            $write = $pdo->prepareStrict(
                "UPDATE $target SET $column = ? WHERE `id` = ? AND BINARY $column <=> BINARY ?"
            );
            $write->bindValue(1, $value);
            $write->bindValue(2, $id, PDO::PARAM_INT);
            $write->bindValue(3, $expected, $expected === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $write->execute();
            if ($write->rowCount() !== 1) {
                $this->log('admin_upload_conflict_after_processing', ILogger::WARNING);
                return GenericRestApiJsonModel::response(409, 'The cell has changed. Refresh before retrying.');
            }
            $this->failureReason = 'Stored file reference verification failed.';
            $read->execute();
            $saved = $read->fetchColumn();
            if ($saved !== $value) {
                throw new RuntimeException('The stored reference did not round-trip.');
            }
            $discard = false;
            $this->failureReason = 'Database commit could not be confirmed.';
            if (!$pdo->commit()) {
                throw new RuntimeException('Upload commit failed.');
            }
            $this->log('admin_upload_committed', ILogger::INFO);
            if ($handler instanceof AdminUploadCommitHandlerInterface) {
                try {
                    $handler->afterCommit($expected, $value);
                } catch (Throwable $error) {
                    $this->log('admin_upload_cleanup_failed', ILogger::WARNING, 'Post-commit cleanup failed.');
                }
            }
            return (object) ['httpCode' => 200, 'rest' => (object) ['value' => $saved]];
        } finally {
            try {
                $this->rollbackIfActive($pdo);
            } finally {
                if ($discard && $value !== $expected) {
                    try {
                        $handler->discard($value);
                    } catch (Throwable $cleanupError) {
                        $this->failureReason = 'Cleanup of the new file failed.';
                        throw $cleanupError;
                    }
                }
            }
        }
    }

    /** A failed statement can already have rolled back the transaction (for example after a deadlock). */
    private function rollbackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    private function upload(): stdClass
    {
        $server = $this->superglobals->server;
        $post = $this->superglobals->post;
        $get = $this->superglobals->get;
        if (($server['REQUEST_METHOD'] ?? null) !== 'POST') {
            return GenericRestApiJsonModel::response(405, 'Method not allowed.');
        }
        if (
            !$this->configuration->flag->status(SeablastConstant::FLAG_USER_IS_AUTHENTICATED)
            || !$this->configuration->exists(SeablastConstant::USER_ROLE_ID)
            || !in_array($this->configuration->getInt(SeablastConstant::USER_ROLE_ID), [1, 2], true)
        ) {
            return GenericRestApiJsonModel::response(403, 'Upload unavailable.');
        }
        $type = $server['CONTENT_TYPE'] ?? null;
        if (!is_string($type) || strtolower(trim(explode(';', $type, 2)[0])) !== 'multipart/form-data') {
            return GenericRestApiJsonModel::response(415, 'Expected multipart form data.');
        }
        if (!$post && !$_FILES && !empty($server['CONTENT_LENGTH'])) {
            $this->log('admin_upload_size_rejected', ILogger::WARNING, 'empty or oversized multipart body.');
            return GenericRestApiJsonModel::response(413, 'Empty or oversized upload. Check the server size limit.');
        }
        $token = $post['csrfToken'] ?? null;
        if (!is_string($token) || !(new CsrfTokenManager())->isTokenValid(new CsrfToken('sb_json', $token))) {
            return GenericRestApiJsonModel::response(401, 'Invalid CSRF token. Refresh before retrying.');
        }
        $table = $get['t'] ?? null;
        $field = $get['key'] ?? null;
        $helper = new AdminHelper($this->configuration, $this->superglobals);
        $helper->populateSelectedTable();
        if (
            !is_string($table) || !in_array($table, $helper->allowedTables, true)
            || !is_string($field) || !in_array($field, $helper->getAllowedColumns()['edit'] ?? [], true)
        ) {
            return GenericRestApiJsonModel::response(403, 'Upload unavailable.');
        }
        $class = $helper->getUploadHandlers()[$field] ?? null;
        if ($class === null) {
            return GenericRestApiJsonModel::response(403, 'Upload unavailable.');
        }

        $id = $get['id'] ?? null;
        if (
            !is_string($id) || preg_match('/\A-?[1-9][0-9]*\z/', $id) !== 1
            || filter_var($id, FILTER_VALIDATE_INT) === false
        ) {
            return GenericRestApiJsonModel::response(400, 'A nonzero integer id is required.');
        }
        $raw = $post['expected'] ?? null;
        $expected = null;
        if ($raw !== 'null') {
            // Only a JSON string is valid here. Do not materialize arrays or objects from the request.
            $expected = is_string($raw) && substr($raw, 0, 1) === '"' ? json_decode($raw, false, 2) : null;
            if (!is_string($expected)) {
                return GenericRestApiJsonModel::response(400, 'Expected the original cell value.');
            }
        }
        $file = $_FILES['file'] ?? null;
        if (count($_FILES) !== 1 || !is_array($file) || !is_int($file['error'] ?? null)) {
            return GenericRestApiJsonModel::response(400, 'Select one file.');
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $this->log('admin_upload_size_rejected', ILogger::WARNING, 'file exceeds PHP or form size limit.');
            return GenericRestApiJsonModel::response(413, 'File too large.');
        }
        if (in_array($file['error'], [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE], true)) {
            $this->log('admin_upload_failed', ILogger::ERROR, 'Temporary file storage failed.');
        }
        $path = $file['tmp_name'] ?? null;
        $name = $file['name'] ?? null;
        if (
            $file['error'] !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)
            || !is_string($name) || $name === '' || preg_match('/[\/\\\\\x00-\x1f\x7f]/', $name)
        ) {
            return GenericRestApiJsonModel::response(400, 'Select one complete file.');
        }
        $bytes = filesize($path);
        if ($bytes === false || $bytes < 1) {
            return GenericRestApiJsonModel::response(400, 'The uploaded file is empty or unreadable.');
        }
        $this->fileBytes = $bytes;
        $this->log('admin_upload_received', ILogger::DEBUG);
        $handler = new $class($this->configuration);
        if ($bytes > $handler->maxBytes()) {
            $this->log('admin_upload_size_rejected', ILogger::WARNING, 'file exceeds field size limit.');
            return GenericRestApiJsonModel::response(413, 'File too large for this field.');
        }
        return $this->persist($handler, $path, $name, $table, $field, (int) $id, $expected);
    }
}
