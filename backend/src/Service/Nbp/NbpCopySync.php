<?php

declare(strict_types=1);

namespace App\Service\Nbp;

use App\Constant\Nbp;
use App\Exception\NbpUnavailableException;
use Symfony\Component\Lock\LockFactory;

/**
 * Fills a local copy of NBP data up to yesterday. A copy starts on its first day (App\Constant\Nbp); each fill
 * fetches from the day after the newest stored one to yesterday, in ranges NBP accepts, and stores each answer at
 * once. Today is never fetched: NBP may not have published it yet. After a weekend or a holiday NBP has nothing newer,
 * the fill ends with nothing stored, and the next working day closes the gap.
 *
 * Only one fill of a copy runs at a time: one that finds another one running gives up at once, without waiting or
 * fetching.
 */
final readonly class NbpCopySync
{
    public function __construct(private LockFactory $lockFactory)
    {
    }

    /**
     * @param \DateTimeImmutable $today the day of the request: the copy is filled up to the day before
     *
     * @throws NbpUnavailableException when NBP fails; what was stored before stays, the next fill goes on from there
     */
    public function sync(NbpCopy $copy, \DateTimeImmutable $today): NbpSyncResult
    {
        $lock = $this->lockFactory->createLock($copy->lockName());
        if (!$lock->acquire(blocking: false)) {
            return new NbpSyncResult(NbpSyncStatus::InProgress, 0);
        }

        try {
            $added = $this->fill($copy, $today->setTime(0, 0));
        } finally {
            $lock->release();
        }

        return 0 === $added
            ? new NbpSyncResult(NbpSyncStatus::UpToDate, 0)
            : new NbpSyncResult(NbpSyncStatus::Updated, $added);
    }

    private function fill(NbpCopy $copy, \DateTimeImmutable $today): int
    {
        $last = $copy->lastDay();
        $from = null === $last ? $copy->firstDay() : $last->modify('+1 day');
        $yesterday = $today->modify('-1 day');
        $added = 0;

        while ($from <= $yesterday) {
            $to = min($from->modify(sprintf('+%d days', Nbp::MAX_RANGE_DAYS)), $yesterday);
            $added += $copy->fetchAndStore($from, $to);
            $from = $to->modify('+1 day');
        }

        return $added;
    }
}
