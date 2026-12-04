<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Constant\Currencies;
use App\Entity\CurrencyExchangeRate;
use App\Entity\GoldPrice;
use App\Exception\NbpUnavailableException;
use App\Repository\BankRepository;
use App\Repository\CurrencyRepository;
use App\Repository\GoldAssetRepository;
use App\Repository\NbpChfRateRepository;
use App\Repository\NbpGoldPriceRepository;
use App\Service\Nbp\NbpChfRateCopy;
use App\Service\Nbp\NbpCopySync;
use App\Service\Nbp\NbpGoldPriceCopy;
use App\Util\EntityOrThrow;
use Doctrine\ORM\EntityManagerInterface;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The demonstration rates of CHF and gold prices: entries as if typed in by hand, about one a week, a little off the
 * NBP copies, from the first day of each copy to yesterday, so the charts of a fresh installation look lived-in on any
 * day. Replaces every CHF rate of the banks and every gold price; the banks and the gold assets come from the database.
 */
final readonly class DemoMarketData
{
    /** The same seed on every run: the same data for the same NBP days, so a wrong-looking chart can be repeated. */
    public const int SEED = 20260124;

    /** A new entry 7 to 10 days after the previous one, on the first NBP day from then on. */
    public const int MIN_GAP_DAYS = 7;
    public const int MAX_GAP_DAYS = 10;

    /** A bank buys CHF below NBP: the first bank 0.8% below, each next one 0.6% lower still... */
    private const float BANK_MARGIN = 0.008;
    private const float BANK_MARGIN_STEP = 0.006;

    /** ...and wanders up to 0.4% around it. */
    private const float BANK_WANDER = 0.004;

    /** A gold price wanders up to 3% around the NBP value of the asset's ounces. */
    private const float GOLD_WANDER = 0.03;

    public function __construct(
        private NbpCopySync $sync,
        private NbpGoldPriceCopy $goldCopy,
        private NbpChfRateCopy $chfCopy,
        private NbpGoldPriceRepository $nbpGoldPrices,
        private NbpChfRateRepository $nbpChfRates,
        private BankRepository $banks,
        private GoldAssetRepository $goldAssets,
        private CurrencyRepository $currencies,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Brings both NBP copies up to yesterday, then replaces the rates and the prices in one transaction.
     *
     * @return array{rates: int, prices: int} how many were stored
     *
     * @throws NbpUnavailableException when NBP fails; nothing is replaced then
     */
    public function load(\DateTimeImmutable $today): array
    {
        $this->sync->sync($this->goldCopy, $today);
        $this->sync->sync($this->chfCopy, $today);

        $random = new Randomizer(new Mt19937(self::SEED));
        $chf = EntityOrThrow::require(
            $this->currencies->find(Currencies::TRACKED_FOREIGN_CURRENCY_CODE),
            'CHF currency not found in database.',
        );
        $pln = $this->currencies->findPlnOrThrow();

        $nbpBids = [];
        foreach ($this->nbpChfRates->findAllOldestFirst() as $rate) {
            $nbpBids[] = [$rate->getRateDate(), $rate->getBidAsMoney()->getMinorUnits()];
        }
        $rates = [];
        foreach ($this->banks->findWithVisibleAccountIn($chf->getCode()) as $index => $bank) {
            $margin = -(self::BANK_MARGIN + self::BANK_MARGIN_STEP * $index);
            foreach (self::sample($nbpBids, $random, $margin, self::BANK_WANDER) as [$date, $bid]) {
                $rates[] = new CurrencyExchangeRate($bank, $chf, $date, $bid);
            }
        }

        $nbpGoldPrices = $this->nbpGoldPrices->findAllOldestFirst();
        $prices = [];
        foreach ($this->goldAssets->findAllOrdered() as $asset) {
            $nbpValues = [];
            foreach ($nbpGoldPrices as $price) {
                // ounces are kept times 10^4
                $value = intdiv($price->getPricePerOunceAsMoney()->getMinorUnits() * $asset->getOunces(), 10000);
                $nbpValues[] = [$price->getPriceDate(), $value];
            }
            foreach (self::sample($nbpValues, $random, 0.0, self::GOLD_WANDER) as [$date, $value]) {
                $prices[] = new GoldPrice($asset, $date, $value, $pln);
            }
        }

        $this->entityManager->wrapInTransaction(function () use ($chf, $rates, $prices): void {
            $this->entityManager->createQuery('DELETE FROM '.CurrencyExchangeRate::class.' r WHERE r.currency = :chf')
                ->setParameter('chf', $chf)
                ->execute();
            $this->entityManager->createQuery('DELETE FROM '.GoldPrice::class.' p')->execute();
            foreach ([...$rates, ...$prices] as $entry) {
                $this->entityManager->persist($entry);
            }
        });

        return ['rates' => \count($rates), 'prices' => \count($prices)];
    }

    /**
     * Entries every 7 to 10 days on NBP days, each the NBP value moved by the offset and by a deviation that wanders,
     * from one entry to the next, within ±$wander.
     *
     * @param list<array{\DateTimeImmutable, int}> $days NBP days oldest first, with their values in minor units
     *
     * @return list<array{\DateTimeImmutable, int}>
     */
    private static function sample(array $days, Randomizer $random, float $offset, float $wander): array
    {
        $entries = [];
        $next = null;
        $deviation = 0.0;
        foreach ($days as [$date, $value]) {
            if (null !== $next && $date < $next) {
                continue;
            }
            $deviation = max(-$wander, min($wander, $deviation + $random->getFloat(-$wander / 2, $wander / 2)));
            $entries[] = [$date, (int) round($value * (1 + $offset + $deviation))];
            $next = $date->modify(sprintf('+%d days', $random->getInt(self::MIN_GAP_DAYS, self::MAX_GAP_DAYS)));
        }

        return $entries;
    }
}
