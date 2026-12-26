<?php

declare(strict_types=1);

namespace Seablast\Seablast\Tests\Fixtures;

use Seablast\Seablast\Admin\AdminUploadCommitHandlerInterface;
use Seablast\Seablast\Admin\InvalidUploadException;
use Seablast\Seablast\SeablastConfiguration;
use Seablast\Seablast\SeablastConstant as C;

/** Simulate content inspection and server-side renaming without an external converter. */
final class SampleUpload implements AdminUploadCommitHandlerInterface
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

    public function afterCommit(?string $previous, string $saved): void
    {
        if (!$this->configuration->pdo()->inTransaction()) {
            file_put_contents(session_save_path() . '/committed', "$previous $saved\n", FILE_APPEND);
        }
        throw new \RuntimeException('private cleanup details');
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
