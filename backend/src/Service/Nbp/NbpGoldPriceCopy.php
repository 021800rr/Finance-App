<?php

declare(strict_types=1);

namespace App\Service\Nbp;

use App\Constant\Nbp;
use App\Repository\NbpGoldPriceRepository;

/**
 * The copy of NBP's gold prices (nbp_gold_price): the price of a gram of fine gold for every working day.
 */
final readonly class NbpGoldPriceCopy implements NbpCopy
{
    public const string LOCK = 'nbp_gold_price_sync';

    public function __construct(private NbpGoldPriceClient $client, private NbpGoldPriceRepository $repository)
    {
    }

    public function firstDay(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(Nbp::GOLD_PRICES_FIRST_DAY);
    }

    public function lockName(): string
    {
        return self::LOCK;
    }

    public function lastDay(): ?\DateTimeImmutable
    {
        return $this->repository->findLastPriceDate();
    }

    public function fetchAndStore(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        $prices = $this->client->fetch($from, $to);
        $this->repository->addAll($prices);

        return count($prices);
    }
}
