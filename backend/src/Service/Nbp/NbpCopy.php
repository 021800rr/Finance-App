<?php

declare(strict_types=1);

namespace App\Service\Nbp;

use App\Exception\NbpUnavailableException;

/**
 * A local copy of data NBP publishes for every working day (the gold prices, the buying rate of CHF), filled by
 * NbpCopySync: where it starts, what it holds already and how a range of days gets into it.
 */
interface NbpCopy
{
    /** The first day of the copy, at midnight. */
    public function firstDay(): \DateTimeImmutable;

    /** The name of the lock of this copy: one fill of it at a time, while another copy is filled meanwhile. */
    public function lockName(): string;

    /** The newest day of the copy, at midnight; null while the copy is empty. */
    public function lastDay(): ?\DateTimeImmutable;

    /**
     * Fetches the days from $from to $to, both included and at most App\Constant\Nbp::MAX_RANGE_DAYS apart, and
     * stores them all in one transaction.
     *
     * @return int the number of days stored: 0 when NBP has none in the range
     *
     * @throws NbpUnavailableException
     */
    public function fetchAndStore(\DateTimeImmutable $from, \DateTimeImmutable $to): int;
}
