<?php

declare(strict_types=1);

namespace App\Tests\Service\Demo;

use App\Entity\Bank;
use App\Entity\Currency;
use App\Entity\CurrencyExchangeRate;
use App\Entity\GoldAsset;
use App\Entity\GoldForm;
use App\Entity\GoldPrice;
use App\Exception\NbpUnavailableException;
use App\Service\Demo\DemoMarketData;
use App\Tests\DatabaseTestTrait;
use App\Tests\Util\MockNbpResponses;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * On the banks of the fixtures, two of them with a visible CHF account (Bank1, Bank4), and a gold asset of 1 oz.
 */
final class DemoMarketDataTest extends KernelTestCase
{
    use DatabaseTestTrait;

    private const string TODAY = '2026-06-01';

    /** A Saturday */
    private const string TYPED_IN = '2026-01-03';

    private DemoMarketData $demoMarketData;

    private MockNbpResponses $nbp;

    /** @var array<string, float> the NBP buying rate of CHF by day */
    private array $nbpBids = [];

    /** @var array<string, float> the NBP price of a gram of gold by day */
    private array $nbpGramPrices = [];

    protected function setUp(): void
    {
        $this->initEntityManager(self::bootKernel());
        $demoMarketData = self::getContainer()->get(DemoMarketData::class);
        self::assertInstanceOf(DemoMarketData::class, $demoMarketData);
        $this->demoMarketData = $demoMarketData;
        $nbp = self::getContainer()->get(MockNbpResponses::class);
        self::assertInstanceOf(MockNbpResponses::class, $nbp);
        $this->nbp = $nbp;

        // A gold asset, and a rate and a price typed in by hand on a day NBP does not publish.
        $em = $this->em();
        $form = self::require($em->getRepository(GoldForm::class)->findOneBy(['name' => 'sztabka']));
        $asset = new GoldAsset($form, 10000, 'Bar 1oz');
        $bank = self::require($em->getRepository(Bank::class)->findOneBy(['name' => 'Bank1']));
        $chf = self::require($em->find(Currency::class, 'CHF'));
        $pln = self::require($em->find(Currency::class, 'PLN'));
        $typedIn = new \DateTimeImmutable(self::TYPED_IN);
        $em->persist($asset);
        $em->persist(new CurrencyExchangeRate($bank, $chf, $typedIn, 44000));
        $em->persist(new GoldPrice($asset, $typedIn, 1400000, $pln));
        $em->flush();

        // Every working day from the first day of each copy to yesterday, with values that change from day to day.
        $day = new \DateTimeImmutable('2026-01-24');
        for ($i = 0; $day < new \DateTimeImmutable(self::TODAY); $day = $day->modify('+1 day'), ++$i) {
            if ((int) $day->format('N') >= 6) {
                continue;
            }
            $this->nbpBids[$day->format('Y-m-d')] = round(4.5 + $i * 0.001, 4);
            if ($day >= new \DateTimeImmutable('2026-03-22')) {
                $this->nbpGramPrices[$day->format('Y-m-d')] = round(470 + $i * 0.25, 2);
            }
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->closeEntityManager();
    }

    public function testItFillsTheNbpCopiesAndReplacesTheRatesAndPricesOfTheFixtures(): void
    {
        $this->queueNbp();

        $stored = $this->demoMarketData->load(new \DateTimeImmutable(self::TODAY));

        self::assertSame([
            'https://api.nbp.pl/api/cenyzlota/2026-03-22/2026-05-31?format=json',
            'https://api.nbp.pl/api/exchangerates/rates/c/chf/2026-01-24/2026-05-31/?format=json',
        ], $this->nbp->requestedUrls);
        $rates = $this->rates();
        $prices = $this->prices();
        self::assertSame(['rates' => \count($rates), 'prices' => \count($prices)], $stored);
        self::assertSame(['Bank1', 'Bank4'], array_values(array_unique(array_column($rates, 'bank'))));
        self::assertSame(['Bar 1oz'], array_values(array_unique(array_column($prices, 'asset'))));
        // The entries typed in by hand are gone.
        self::assertNotContains(self::TYPED_IN, array_column([...$rates, ...$prices], 'day'));
    }

    public function testAnEntryComesEvery7To10DaysOnAnNbpDay(): void
    {
        $this->queueNbp();

        $this->demoMarketData->load(new \DateTimeImmutable(self::TODAY));

        $this->assertEveryFewNbpDays($this->rates(), 'bank', $this->nbpBids);
        $this->assertEveryFewNbpDays($this->prices(), 'asset', $this->nbpGramPrices);
    }

    public function testABankBuysBelowNbpAndAGoldPriceStaysNearTheNbpValueOfItsOunces(): void
    {
        $this->queueNbp();

        $this->demoMarketData->load(new \DateTimeImmutable(self::TODAY));

        foreach ($this->rates() as $rate) {
            $bid = $this->nbpBids[$rate['day']] * 10000;
            self::assertLessThan($bid, $rate['value']);
            self::assertGreaterThan($bid * 0.97, $rate['value']);
        }
        foreach ($this->prices() as $price) {
            $ounce = $this->nbpGramPrices[$price['day']] * 100 * 31.1034768;
            self::assertEqualsWithDelta($ounce, $price['value'], $ounce * 0.03 + 1);
        }
    }

    public function testTheSameNbpDaysGiveTheSameData(): void
    {
        $this->queueNbp();
        $this->demoMarketData->load(new \DateTimeImmutable(self::TODAY));
        $rates = $this->rates();
        $prices = $this->prices();

        // The copies end on Friday, NBP has nothing for the weekend.
        $this->nbp->queue(self::noData(), self::noData());
        $this->demoMarketData->load(new \DateTimeImmutable(self::TODAY));

        self::assertSame($rates, $this->rates());
        self::assertSame($prices, $this->prices());
    }

    public function testAFailureOfNbpLeavesTheDataAsTheyWere(): void
    {
        $rates = $this->rates();
        $prices = $this->prices();
        $this->nbp->queue(new MockResponse('', ['http_code' => 503]));

        try {
            $this->demoMarketData->load(new \DateTimeImmutable(self::TODAY));
            self::fail('NBP failed, the load did not.');
        } catch (NbpUnavailableException) {
        }

        self::assertSame($rates, $this->rates());
        self::assertSame($prices, $this->prices());
    }

    /**
     * @param list<array{bank?: string, asset?: string, day: string, value: int}> $entries
     * @param array<string, float>                                                $nbpDays
     */
    private function assertEveryFewNbpDays(array $entries, string $line, array $nbpDays): void
    {
        $previous = [];
        foreach ($entries as $entry) {
            self::assertArrayHasKey($entry['day'], $nbpDays);
            $name = (string) ($entry[$line] ?? '');
            if (isset($previous[$name])) {
                $gap = (int) new \DateTimeImmutable($previous[$name])
                    ->diff(new \DateTimeImmutable($entry['day']))
                    ->days;
                // 7 to 10 days, then on to the next working day: at most 2 more after a weekend
                self::assertGreaterThanOrEqual(DemoMarketData::MIN_GAP_DAYS, $gap);
                self::assertLessThanOrEqual(DemoMarketData::MAX_GAP_DAYS + 2, $gap);
            }
            $previous[$name] = $entry['day'];
        }
    }

    private static function noData(): MockResponse
    {
        return new MockResponse('404 NotFound - Not Found - Brak danych', ['http_code' => 404]);
    }

    /**
     * @template T of object
     *
     * @param T|null $entity
     *
     * @return T
     */
    private static function require(?object $entity): object
    {
        self::assertNotNull($entity);

        return $entity;
    }

    private function queueNbp(): void
    {
        $gold = [];
        foreach ($this->nbpGramPrices as $day => $price) {
            $gold[] = ['data' => $day, 'cena' => $price];
        }
        $rates = [];
        foreach ($this->nbpBids as $day => $bid) {
            $rates[] = ['effectiveDate' => $day, 'bid' => $bid, 'ask' => $bid + 0.1];
        }
        $this->nbp->queue(
            new MockResponse(json_encode($gold, \JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['table' => 'C', 'code' => 'CHF', 'rates' => $rates], \JSON_THROW_ON_ERROR)),
        );
    }

    /**
     * @return list<array{bank: string, day: string, value: int}> the CHF rates, by bank and day
     */
    private function rates(): array
    {
        /** @var list<array{bank: string, day: string, value: int}> $rows */
        $rows = $this->em()->getConnection()->fetchAllAssociative(
            'SELECT b.name AS bank, r.rate_date AS day, r.rate_to_pln_minor_units AS value '
            ."FROM currency_exchange_rate r JOIN bank b ON b.id = r.bank_id WHERE r.currency_code = 'CHF' "
            .'ORDER BY b.id, r.rate_date',
        );

        return $rows;
    }

    /**
     * @return list<array{asset: string, day: string, value: int}> the gold prices, by asset and day
     */
    private function prices(): array
    {
        /** @var list<array{asset: string, day: string, value: int}> $rows */
        $rows = $this->em()->getConnection()->fetchAllAssociative(
            'SELECT a.description AS asset, p.price_date AS day, p.price_pln_minor_units AS value '
            .'FROM gold_price p JOIN gold_asset a ON a.id = p.gold_asset_id ORDER BY a.id, p.price_date',
        );

        return $rows;
    }
}
