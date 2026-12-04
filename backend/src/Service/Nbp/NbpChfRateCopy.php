<?php

declare(strict_types=1);

namespace App\Service\Nbp;

use App\Constant\Nbp;
use App\Repository\NbpChfRateRepository;

/**
 * The copy of NBP's buying rate of CHF (nbp_chf_rate): table C, "bid", for every working day.
 */
final readonly class NbpChfRateCopy implements NbpCopy
{
    public const string LOCK = 'nbp_chf_rate_sync';

    public function __construct(private NbpChfRateClient $client, private NbpChfRateRepository $repository)
    {
    }

    public function firstDay(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(Nbp::CHF_RATES_FIRST_DAY);
    }

    public function lockName(): string
    {
        return self::LOCK;
    }

    public function lastDay(): ?\DateTimeImmutable
    {
        return $this->repository->findLastRateDate();
    }

    public function fetchAndStore(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        $rates = $this->client->fetch($from, $to);
        $this->repository->addAll($rates);

        return count($rates);
    }
}
