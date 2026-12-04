<?php

declare(strict_types=1);

namespace App\Service\Nbp;

final readonly class NbpSyncResult
{
    public function __construct(
        public NbpSyncStatus $status,
        /** The number of days stored, 0 unless the status is Updated. */
        public int $addedCount,
    ) {
    }
}
