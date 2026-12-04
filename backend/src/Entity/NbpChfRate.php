<?php

declare(strict_types=1);

namespace App\Entity;

use App\Constant\Currencies;
use App\Entity\Trait\NumericGuardTrait;
use App\Entity\Trait\TimestampTrait;
use App\Repository\NbpChfRateRepository;
use App\Util\BusinessDateRange;
use App\ValueObject\Money;
use Doctrine\ORM\Mapping as ORM;

/**
 * The buying rate of CHF (PLN per 1 CHF) that NBP published for a day in its table C ("bid"): the local copy of it,
 * one row per working day (NbpCopySync). Not the rates entered by hand for the banks (CurrencyExchangeRate).
 */
#[ORM\Entity(repositoryClass: NbpChfRateRepository::class)]
#[ORM\Table(name: 'nbp_chf_rate')]
#[ORM\UniqueConstraint(name: 'uniq_nbp_chf_rate_date', columns: ['rate_date'])]
class NbpChfRate
{
    use TimestampTrait;
    use NumericGuardTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $rateDate;

    #[ORM\Column(name: 'bid_minor_units', type: 'bigint')]
    private int $bid;

    /**
     * @param int $bid the rate times 10^4 (Currencies::EXCHANGE_RATE_SCALE), e.g. 47461 for 4.7461
     */
    public function __construct(\DateTimeImmutable $rateDate, int $bid)
    {
        BusinessDateRange::assertContains($rateDate);
        self::assertInRange($bid, 1, 999999, 'Bid');

        $this->rateDate = $rateDate->setTime(0, 0, 0);
        $this->bid = $bid;
    }

    public function getRateDate(): \DateTimeImmutable
    {
        return $this->rateDate;
    }

    /**
     * PLN for 1 CHF, at the scale of the exchange rates.
     */
    public function getBidAsMoney(): Money
    {
        return Money::fromMinorUnits(
            $this->bid,
            Currencies::SETTLEMENT_CURRENCY_CODE,
            Currencies::EXCHANGE_RATE_SCALE,
        );
    }
}
