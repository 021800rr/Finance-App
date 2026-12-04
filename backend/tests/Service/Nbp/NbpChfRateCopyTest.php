<?php

declare(strict_types=1);

namespace App\Tests\Service\Nbp;

use App\Entity\NbpChfRate;
use App\Repository\NbpChfRateRepository;
use App\Service\Nbp\NbpApi;
use App\Service\Nbp\NbpChfRateClient;
use App\Service\Nbp\NbpChfRateCopy;
use App\Service\Nbp\NbpCopySync;
use App\Service\Nbp\NbpGoldPriceCopy;
use App\Service\Nbp\NbpSyncResult;
use App\Service\Nbp\NbpSyncStatus;
use App\Tests\DatabaseTestTrait;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalPostgreSqlStore;

/**
 * What the copy of the buying rate of CHF does differently from the copy of the gold prices; the fill itself is
 * checked in NbpCopySyncTest.
 */
final class NbpChfRateCopyTest extends KernelTestCase
{
    use DatabaseTestTrait;

    /** @var list<string> */
    private array $requestedUrls = [];

    /** @var list<MockResponse> */
    private array $answers = [];

    private NbpChfRateRepository $repository;

    protected function setUp(): void
    {
        $this->initEntityManager(self::bootKernel());
        $repository = self::getContainer()->get(NbpChfRateRepository::class);
        self::assertInstanceOf(NbpChfRateRepository::class, $repository);
        $this->repository = $repository;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->closeEntityManager();
    }

    public function testAnEmptyCopyIsFilledFrom24January2026ToYesterday(): void
    {
        $this->answers = [new MockResponse('{"table":"C","code":"CHF","rates":['
            .'{"effectiveDate":"2026-01-26","bid":4.4936,"ask":4.5844},'
            .'{"effectiveDate":"2026-12-03","bid":4.7461,"ask":4.8419}]}')];

        $result = $this->sync($this->lockFactory(), '2026-12-04');

        self::assertSame(
            ['https://api.nbp.pl/api/exchangerates/rates/c/chf/2026-01-24/2026-12-03/?format=json'],
            $this->requestedUrls,
        );
        self::assertSame(NbpSyncStatus::Updated, $result->status);
        self::assertSame(2, $result->addedCount);
        self::assertSame(['2026-01-26' => 44936, '2026-12-03' => 47461], $this->stored());
    }

    public function testTheFillStartsTheDayAfterTheNewestStoredRate(): void
    {
        $this->em()->persist(new NbpChfRate(new \DateTimeImmutable('2026-12-02'), 47794));
        $this->em()->flush();
        $this->answers = [new MockResponse('{"table":"C","code":"CHF","rates":['
            .'{"effectiveDate":"2026-12-03","bid":4.7461,"ask":4.8419}]}')];

        $this->sync($this->lockFactory(), '2026-12-04');

        self::assertSame(
            ['https://api.nbp.pl/api/exchangerates/rates/c/chf/2026-12-03/2026-12-03/?format=json'],
            $this->requestedUrls,
        );
        self::assertSame(['2026-12-02' => 47794, '2026-12-03' => 47461], $this->stored());
    }

    public function testAFillOfTheGoldPricesDoesNotHoldItUp(): void
    {
        // Another request, on a connection of its own, is filling the gold prices.
        /** @var array{driver: 'pdo_pgsql'} $params */
        $params = $this->em()->getConnection()->getParams();
        $otherRequest = DriverManager::getConnection($params);
        $goldLock = new LockFactory(new DoctrineDbalPostgreSqlStore($otherRequest))->createLock(NbpGoldPriceCopy::LOCK);
        self::assertTrue($goldLock->acquire());
        $this->answers = [new MockResponse('404 NotFound - Not Found - Brak danych', ['http_code' => 404])];

        try {
            $result = $this->sync($this->lockFactory(), '2026-12-04');
        } finally {
            $goldLock->release();
            $otherRequest->close();
        }

        self::assertSame(NbpSyncStatus::UpToDate, $result->status);
        self::assertCount(1, $this->requestedUrls);
    }

    private function sync(LockFactory $lockFactory, string $today): NbpSyncResult
    {
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requestedUrls[] = $url;
            $answer = array_shift($this->answers);
            self::assertNotNull($answer, 'Unexpected request to NBP: '.$url);

            return $answer;
        }, 'https://api.nbp.pl');
        $copy = new NbpChfRateCopy(new NbpChfRateClient(new NbpApi($http)), $this->repository);

        return new NbpCopySync($lockFactory)->sync($copy, new \DateTimeImmutable($today));
    }

    private function lockFactory(): LockFactory
    {
        return new LockFactory(new DoctrineDbalPostgreSqlStore($this->em()->getConnection()));
    }

    /**
     * @return array<string, int> the buying rate times 10^4 by day
     */
    private function stored(): array
    {
        /** @var list<array{rate_date: string, bid_minor_units: int}> $rows */
        $rows = $this->em()->getConnection()->fetchAllAssociative(
            'SELECT rate_date, bid_minor_units FROM nbp_chf_rate ORDER BY rate_date',
        );

        return array_column($rows, 'bid_minor_units', 'rate_date');
    }
}
