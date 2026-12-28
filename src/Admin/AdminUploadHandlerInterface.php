<?php

declare(strict_types=1);

namespace Seablast\Seablast\Admin;

use Seablast\Seablast\SeablastConfiguration;

/** @api Application storage for a Poseidon upload field. Only Seablast writes the row. */
interface AdminUploadHandlerInterface
{
    /** Construction, accept() and maxBytes() also run when displaying the table. Do no file processing there. */
    public function __construct(SeablastConfiguration $configuration);

    /** File picker hint, e.g. "image/png". An empty string allows any selection. */
    public function accept(): string;

    /** Remove only the new, unpublished artifact returned by this instance's store() after a failed write. */
    public function discard(string $value): void;

    /** Maximum allowed input size in bytes, strictly positive. */
    public function maxBytes(): int;

    /**
     * Validate actual content, process and store a new file without overwriting existing files.
     * The original name is untrusted. Clean up partial artifacts on failure before throwing.
     *
     * @return string New unique, nonempty UTF-8 reference to save and display.
     * @throws InvalidUploadException For rejected file content. Other failures produce a generic server error.
     */
    public function store(string $temporaryPath, string $originalName): string;
}
