<?php

declare(strict_types=1);

namespace App\Entity;

use App\Constant\Currencies;
use App\Constant\Gold;
use App\Entity\Trait\NumericGuardTrait;
use App\Entity\Trait\TimestampTrait;
use App\Repository\NbpGoldPriceRepository;
use App\Util\BusinessDateRange;
use App\ValueObject\Money;
use Doctrine\ORM\Mapping as ORM;

/**
 * The price of one gram of fine gold (1000) in PLN that NBP published for a day: the local copy of NBP's gold prices,
 * one row per working day (NbpCopySync). Not the prices entered by hand for the gold assets (GoldPrice).
 */
#[ORM\Entity(repositoryClass: NbpGoldPriceRepository::class)]
#[ORM\Table(name: 'nbp_gold_price')]
#[ORM\UniqueConstraint(name: 'uniq_nbp_gold_price_date', columns: ['price_date'])]
class NbpGoldPrice
{
    use TimestampTrait;
    use NumericGuardTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $priceDate;

    #[ORM\Column(name: 'price_per_gram_minor_units', type: 'bigint')]
    private int $pricePerGram;

    public function __construct(\DateTimeImmutable $priceDate, int $pricePerGram)
    {
        BusinessDateRange::assertContains($priceDate);
        self::assertInRange($pricePerGram, 1, 99999999, 'Price per gram');

        $this->priceDate = $priceDate->setTime(0, 0, 0);
        $this->pricePerGram = $pricePerGram;
    }

    public function getPriceDate(): \DateTimeImmutable
    {
        return $this->priceDate;
    }

    public function getPricePerGramAsMoney(): Money
    {
        return Money::fromMinorUnits($this->pricePerGram, Currencies::SETTLEMENT_CURRENCY_CODE);
    }

    /**
     * What one troy ounce of fine gold was worth at this price, rounded to the grosz.
     */
    public function getPricePerOunceAsMoney(): Money
    {
        return $this->getPricePerGramAsMoney()->multiply(Gold::TROY_OUNCE_GRAMS, Gold::TROY_OUNCE_GRAMS_SCALE);
    }
}
