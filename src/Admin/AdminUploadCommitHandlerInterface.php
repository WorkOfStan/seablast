<?php

declare(strict_types=1);

namespace Seablast\Seablast\Admin;

/** Optional application cleanup after a confirmed Poseidon upload commit. */
interface AdminUploadCommitHandlerInterface extends AdminUploadHandlerInterface
{
    /** Check for shared references before retiring any prior file. Failure cannot undo the commit. */
    public function afterCommit(?string $previous, string $saved): void;
}
