<?php

declare(strict_types=1);

namespace App\Tests\Service\Nbp;

use App\Entity\NbpGoldPrice;
use App\Exception\NbpUnavailableException;
use App\Repository\NbpGoldPriceRepository;
use App\Service\Nbp\NbpApi;
use App\Service\Nbp\NbpCopySync;
use App\Service\Nbp\NbpGoldPriceClient;
use App\Service\Nbp\NbpGoldPriceCopy;
use App\Service\Nbp\NbpSyncResult;
use App\Service\Nbp\NbpSyncStatus;
use App\Tests\DatabaseTestTrait;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalPostgreSqlStore;

/**
 * The fill of a copy of NBP data, on the copy of the gold prices; NbpChfRateCopyTest checks what the copy of the rate
 * of CHF does differently.
 */
final class NbpCopySyncTest extends KernelTestCase
{
    use DatabaseTestTrait;

    private const string NBP = 'https://api.nbp.pl/api/cenyzlota/';

    /** @var list<string> */
    private array $requestedUrls = [];

    /** @var list<MockResponse> */
    private array $answers = [];

    private NbpGoldPriceRepository $repository;

    protected function setUp(): void
    {
        $this->initEntityManager(self::bootKernel());
        $repository = self::getContainer()->get(NbpGoldPriceRepository::class);
        self::assertInstanceOf(NbpGoldPriceRepository::class, $repository);
        $this->repository = $repository;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->closeEntityManager();
    }

    public function testAnEmptyCopyIsFilledFromTheFirstDayToYesterday(): void
    {
        $this->answers = [
            new MockResponse('[{"data":"2026-03-23","cena":555.59},{"data":"2026-12-03","cena":475.33}]'),
        ];

        $result = $this->sync('2026-12-04');

        self::assertSame([self::NBP.'2026-03-22/2026-12-03?format=json'], $this->requestedUrls);
        self::assertSame(NbpSyncStatus::Updated, $result->status);
        self::assertSame(2, $result->addedCount);
        self::assertSame(['2026-03-23' => 55559, '2026-12-03' => 47533], $this->stored());
    }

    public function testTheFillStartsTheDayAfterTheNewestStoredPrice(): void
    {
        $this->store('2026-11-27');
        $this->answers = [
            new MockResponse('[{"data":"2026-11-30","cena":481.35},{"data":"2026-12-01","cena":481.66}]'),
        ];

        $result = $this->sync('2026-12-02');

        self::assertSame([self::NBP.'2026-11-28/2026-12-01?format=json'], $this->requestedUrls);
        self::assertSame(2, $result->addedCount);
        self::assertSame(['2026-11-27', '2026-11-30', '2026-12-01'], array_keys($this->stored()));
    }

    public function testACopyThatEndsYesterdayIsNotFetchedAgain(): void
    {
        $this->store('2026-12-03');

        $result = $this->sync('2026-12-04');

        self::assertSame([], $this->requestedUrls);
        self::assertSame(NbpSyncStatus::UpToDate, $result->status);
        self::assertSame(0, $result->addedCount);
    }

    public function testTodayIsNeverFetchedWhateverTheTimeOfDay(): void
    {
        $this->store('2026-12-02');
        $this->answers = [new MockResponse('[{"data":"2026-12-03","cena":475.33}]')];

        $this->sync('2026-12-04 23:59:59');

        self::assertSame([self::NBP.'2026-12-03/2026-12-03?format=json'], $this->requestedUrls);
    }

    public function testAWeekendWithoutPricesLeavesTheCopyUpToDate(): void
    {
        $this->store('2026-11-27');
        $this->answers = [new MockResponse('404 NotFound - Not Found - Brak danych', ['http_code' => 404])];

        $result = $this->sync('2026-11-30');

        self::assertSame([self::NBP.'2026-11-28/2026-11-29?format=json'], $this->requestedUrls);
        self::assertSame(NbpSyncStatus::UpToDate, $result->status);
        self::assertSame(['2026-11-27'], array_keys($this->stored()));
    }

    public function testARangeLongerThanNbpAcceptsIsFetchedInPartsOfAtMost367Days(): void
    {
        $this->answers = [
            new MockResponse('[{"data":"2026-03-23","cena":555.59}]'),
            new MockResponse('[{"data":"2027-03-25","cena":600}]'),
        ];

        $result = $this->sync('2027-06-01');

        self::assertSame([
            self::NBP.'2026-03-22/2027-03-24?format=json',
            self::NBP.'2027-03-25/2027-05-31?format=json',
        ], $this->requestedUrls);
        self::assertSame(2, $result->addedCount);
    }

    public function testAFailureOfNbpKeepsThePartsStoredBeforeIt(): void
    {
        $this->answers = [
            new MockResponse('[{"data":"2026-03-23","cena":555.59}]'),
            new MockResponse('', ['http_code' => 503]),
        ];

        try {
            $this->sync('2027-06-01');
            self::fail('A failure of NBP must reach the caller.');
        } catch (NbpUnavailableException) {
        }

        self::assertSame(['2026-03-23'], array_keys($this->stored()));
        // The lock is released: the next fill runs, from the day after the stored part.
        $this->answers = [new MockResponse('404 NotFound - Not Found - Brak danych', ['http_code' => 404])];
        $this->sync('2026-03-25');
        self::assertSame(self::NBP.'2026-03-24/2026-03-24?format=json', $this->requestedUrls[2]);
    }

    public function testAPartIsStoredWholeOrNotAtAll(): void
    {
        // The second price of the part breaks the unique date: the first one must not stay either.
        $this->store('2026-12-02');

        try {
            $this->repository->addAll([
                new NbpGoldPrice(new \DateTimeImmutable('2026-12-01'), 48166),
                new NbpGoldPrice(new \DateTimeImmutable('2026-12-02'), 47797),
            ]);
            self::fail('A duplicate date must be refused.');
        } catch (UniqueConstraintViolationException) {
        }

        self::assertSame(['2026-12-02' => 47000], $this->stored());
    }

    public function testAFillThatFindsAnotherOneRunningGivesUpWithoutFetching(): void
    {
        // A second, real connection plays the other request, which holds the lock.
        /** @var array{driver: 'pdo_pgsql'} $params */
        $params = $this->em()->getConnection()->getParams();
        $otherRequest = DriverManager::getConnection($params);
        $otherLock = $this->lockFactory($otherRequest)->createLock(NbpGoldPriceCopy::LOCK);
        self::assertTrue($otherLock->acquire());

        try {
            $result = $this->sync('2026-12-04');
        } finally {
            $otherLock->release();
            $otherRequest->close();
        }

        self::assertSame(NbpSyncStatus::InProgress, $result->status);
        self::assertSame(0, $result->addedCount);
        self::assertSame([], $this->requestedUrls);
        self::assertSame([], $this->stored());
    }

    private function sync(string $today): NbpSyncResult
    {
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requestedUrls[] = $url;
            $answer = array_shift($this->answers);
            self::assertNotNull($answer, 'Unexpected request to NBP: '.$url);

            return $answer;
        }, 'https://api.nbp.pl');

        $copy = new NbpGoldPriceCopy(new NbpGoldPriceClient(new NbpApi($http)), $this->repository);

        return new NbpCopySync($this->lockFactory($this->em()->getConnection()))
            ->sync($copy, new \DateTimeImmutable($today));
    }

    private function lockFactory(Connection $connection): LockFactory
    {
        return new LockFactory(new DoctrineDbalPostgreSqlStore($connection));
    }

    private function store(string $date): void
    {
        $this->em()->persist(new NbpGoldPrice(new \DateTimeImmutable($date), 47000));
        $this->em()->flush();
    }

    /**
     * @return array<string, int> the price of a gram in grosze by day
     */
    private function stored(): array
    {
        /** @var list<array{price_date: string, price_per_gram_minor_units: int}> $rows */
        $rows = $this->em()->getConnection()->fetchAllAssociative(
            'SELECT price_date, price_per_gram_minor_units FROM nbp_gold_price ORDER BY price_date',
        );

        return array_column($rows, 'price_per_gram_minor_units', 'price_date');
    }
}
