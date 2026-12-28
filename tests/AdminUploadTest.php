<?php

declare(strict_types=1);

namespace Seablast\Seablast\Tests;

use PHPUnit\Framework\TestCase;
use Seablast\Seablast\Admin\UploadLimits;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant as C;
use Webmozart\Assert\Assert;

/** Exercise native multipart parsing and is_uploaded_file() against an isolated testing table. */
final class AdminUploadTest extends TestCase
{
    /** @var string */
    private $address;
    /** @var string */
    private $table;
    /** @var string */
    private $token;

    /** @param string[] $fields */
    private function jsonBody(array $fields): string
    {
        $body = json_encode($fields + ['csrfToken' => $this->token]);
        Assert::string($body);
        return $body;
    }

    /**
     * @param array<string, string> $params
     * @return mixed[]
     */
    private function request(
        int $status,
        string $path,
        array $params = [],
        string $body = '',
        string $type = 'application/json'
    ): array {
        $context = stream_context_create(['http' => [
            'method' => $body === '' ? 'GET' : 'POST',
            'content' => $body,
            'header' => "X-Upload-Id: 0123456789abcdef0123456789abcdef\r\n"
                . "Content-Type: $type\r\nX-Fixture: $this->table\r\nConnection: close",
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
        ]]);
        $query = http_build_query($params + ['t' => $this->table, 'key' => 'path', 'id' => '1']);
        $stream = fopen("http://$this->address$path?$query", 'r', false, $context);
        Assert::resource($stream);
        $metadata = stream_get_meta_data($stream);
        $content = stream_get_contents($stream);
        fclose($stream);
        Assert::string($content);
        $headers = $metadata['wrapper_data'];
        Assert::isArray($headers);
        Assert::string($headers[0]);
        $this->assertSame($status, (int) explode(' ', $headers[0])[1], $content);
        $this->assertStringNotContainsString('private processor details', $content);
        $result = json_decode($content, true);
        Assert::isArray($result);
        return $result;
    }

    public function testEffectiveLimitsAndRequestReference(): void
    {
        self::assertSame(100, UploadLimits::fileBytes(100, '2G', '0'));
        self::assertSame(1024, UploadLimits::fileBytes(999999, '1k', '2M'));
        self::assertSame(8192, UploadLimits::fileBytes(999999, '0', '12K'));
        self::assertSame(500, UploadLimits::fileBytes(999999, '500', '-1'));
        self::assertSame(0, UploadLimits::fileBytes(100, '1M', '1K'));
        $id = UploadLimits::reference(['HTTP_X_UPLOAD_ID' => "bad\nheader"]);
        self::assertSame(1, preg_match('/^[a-f0-9]{32}$/D', $id));
    }

    public function testMultipartUploadsAndWriteProtection(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__));
        }
        $config = new SeablastConfiguration();
        $defaults = require __DIR__ . '/../conf/default.conf.php';
        Assert::isCallable($defaults);
        $defaults($config);
        $config->setString(C::SB_PHINX_ENVIRONMENT, 'testing');
        $this->table = 'adminupload' . bin2hex(random_bytes(12));
        $physical = $config->dbmsTablePrefix() . $this->table;
        $pdo = $config->pdo();
        $dir = sys_get_temp_dir() . '/' . $this->table;
        $pdo->queryStrict("CREATE TABLE `$physical` (id BIGINT AUTO_INCREMENT PRIMARY KEY,"
            . " path VARCHAR(64) NOT NULL UNIQUE, name VARCHAR(64) NOT NULL) ENGINE=InnoDB");
        try {
            $pdo->queryStrict("INSERT INTO `$physical` (path, name)"
                . " VALUES ('old.txt', 'first'), ('taken.txt', 'next')");
            mkdir($dir, 0700);
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            Assert::resource($socket);
            $address = stream_socket_get_name($socket, false);
            fclose($socket);
            Assert::string($address);
            $this->address = $address;
            $command = (DIRECTORY_SEPARATOR === '/' ? 'exec ' : '') . escapeshellarg(PHP_BINARY)
                . ' -d xdebug.mode=off -d admin_upload_table=' . $this->table
                . ' -d display_errors=0 -d post_max_size=4K -d upload_max_filesize=1K'
                . ' -d session.save_path=' . escapeshellarg($dir)
                . ' -d upload_tmp_dir=' . escapeshellarg($dir)
                . ' -S ' . $address . ' -t ' . escapeshellarg($dir)
                . ' ' . escapeshellarg(__DIR__ . '/Fixtures/admin-upload-router.php');
            $process = proc_open($command, [
                0 => ['pipe', 'r'],
                1 => ['file', $dir . '/server.log', 'a'],
                2 => ['file', $dir . '/server.log', 'a'],
            ], $pipes, dirname(__DIR__), null, ['bypass_shell' => true]);
            Assert::resource($process);
            fclose($pipes[0]);
            $this->waitForServer();
            $token = $this->request(200, '/token')['token'];
            Assert::string($token);
            $this->token = $token;
            $this->request(405, '/api/sb/table-upload');
            $this->request(415, '/api/sb/table-upload', [], $this->jsonBody([]));
            $this->upload(401, 'valid', [], 'invalid');
            foreach (['anonymous', 'wrongRole', 'noView', 'readOnly'] as $denied) {
                $this->upload(403, 'valid', [$denied => '1']);
            }
            $this->upload(403, 'valid', ['key' => 'name']);
            $this->upload(403, 'valid', ['t' => 'unlisted']);
            $this->upload(400, 'valid', ['id' => '1x']);
            $this->upload(404, 'valid', ['id' => '999']);
            $this->upload(400, null);
            $this->upload(413, str_repeat('a', 17));
            $phpLimit = $this->upload(413, str_repeat('a', 1025));
            self::assertSame('File too large.', $phpLimit['message']);
            $postLimit = $this->upload(413, str_repeat('a', 4096));
            self::assertSame('The upload exceeds the server request size limit.', $postLimit['message']);
            $this->upload(422, 'invalid');
            $this->upload(500, 'failure');
            $this->upload(409, 'valid', [], null, 'stale.txt');
            $this->assertFalse(is_file($dir . '/discarded'));
            $this->upload(500, 'duplicate');
            $warnings = file_get_contents($dir . '/warning.log');
            $errors = file_get_contents($dir . '/error.log');
            Assert::string($warnings);
            Assert::string($errors);
            $this->assertStringContainsString('file exceeds field size limit', $warnings);
            $this->assertStringContainsString('invalid or unsupported content', $warnings);
            $this->assertStringContainsString('Application file processing or storage failed.', $errors);
            $this->assertStringContainsString('Database update failed.', $errors);
            $this->assertStringNotContainsString('private processor details', $errors);
            $this->assertStringNotContainsString('taken.txt', $errors);
            $this->assertSame("taken.txt\n", file_get_contents($dir . '/discarded'));

            $this->request(403, '/api/sb/poseidon', [], $this->jsonBody(['val' => 'fake']));
            $this->request(403, '/api/sb/table-row', [], $this->jsonBody(['path' => 'fake']));
            $this->assertSame('old.txt', $pdo->queryStrict("SELECT path FROM `$physical` WHERE id=1")->fetchColumn());
            $this->request(200, '/api/sb/poseidon', ['key' => 'name'], $this->jsonBody(['val' => 'ok']));
            $this->request(200, '/api/sb/table-row', [], $this->jsonBody(['name' => 'new']));
            $this->assertSame('', $pdo->queryStrict("SELECT path FROM `$physical` WHERE name='new'")->fetchColumn());
            $saved = $this->upload(200, 'valid');
            $this->assertSame('server-name.txt', $saved['value']);
            $this->assertSame($saved['value'], $pdo->queryStrict("SELECT path FROM `$physical` WHERE id=1")
                ->fetchColumn());
            $this->upload(409, 'valid');
            $this->assertSame("taken.txt\n", file_get_contents($dir . '/discarded'));
            $this->upload(409, 'race', [], null, 'server-name.txt');
            $log = '';
            foreach (glob($dir . '/*.log') ?: [] as $file) {
                if (basename($file) !== 'server.log') {
                    $log .= file_get_contents($file);
                }
            }
            $events = ['committed', 'conflict_before_processing', 'conflict_after_processing', 'size_rejected'];
            foreach ($events as $event) {
                $this->assertStringContainsString("admin_upload_$event upload=0123456789abcdef0123456789abcdef", $log);
            }
            $this->assertStringNotContainsString('client.txt', $log);
            $this->assertStringNotContainsString('private processor details', $log);
            $this->assertStringNotContainsString($this->token, $log);
            $this->assertSame('winner.txt', $pdo->queryStrict("SELECT path FROM `$physical` WHERE id=1")
                ->fetchColumn());
            $this->assertSame("taken.txt\nloser.txt\n", file_get_contents($dir . '/discarded'));

            $this->assertSame("old.txt server-name.txt\n", file_get_contents($dir . '/committed'));

            if (PHP_INT_SIZE >= 8) {
                // Adjacent integers above 2^53 can compare equal after conversion to a double.
                $pdo->queryStrict("INSERT INTO `$physical` (id, path, name) VALUES"
                    . " (9007199254740995, 'other.txt', 'other'), (9007199254740996, 'big.txt', 'target')");
                $this->upload(200, 'valid', ['id' => '9007199254740996'], null, 'big.txt');
                $this->assertSame('other.txt', $pdo->queryStrict(
                    "SELECT path FROM `$physical` WHERE id=9007199254740995"
                )->fetchColumn());
                $this->assertSame('server-name.txt', $pdo->queryStrict(
                    "SELECT path FROM `$physical` WHERE id=9007199254740996"
                )->fetchColumn());
            }
        } finally {
            if (isset($process) && is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
            $pdo->queryStrict("DROP TABLE `$physical`");
            if (is_dir($dir)) {
                foreach (glob($dir . '/*') ?: [] as $file) {
                    unlink($file);
                }
                rmdir($dir);
            }
        }
    }

    /**
     * @param array<string, string> $params
     * @return mixed[]
     */
    private function upload(
        int $status,
        ?string $contents,
        array $params = [],
        ?string $token = null,
        string $expected = 'old.txt'
    ): array {
        $boundary = 'test-' . bin2hex(random_bytes(8));
        $body = '';
        foreach (['csrfToken' => $token ?? $this->token, 'expected' => json_encode($expected)] as $key => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n";
        }
        if ($contents !== null) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"client.txt\"\r\n"
                . "Content-Type: text/plain\r\n\r\n$contents\r\n";
        }
        return $this->request(
            $status,
            '/api/sb/table-upload',
            $params,
            $body . "--$boundary--\r\n",
            'multipart/form-data; boundary=' . $boundary
        );
    }

    private function waitForServer(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $socket = stream_socket_client(
                'tcp://' . $this->address,
                $code,
                $error,
                0,
                STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT
            );
            Assert::resource($socket);
            $read = [];
            $write = [$socket];
            $except = [$socket];
            $ready = stream_select($read, $write, $except, 0, 50000) > 0
                && stream_socket_get_name($socket, true) !== false;
            fclose($socket);
            if ($ready) {
                return;
            }
            usleep(50000);
        }
        $this->fail('Upload fixture did not start.');
    }
}
