<?php

declare(strict_types=1);

namespace App\Tests\Service\Nbp;

use App\Entity\NbpChfRate;
use App\Exception\NbpUnavailableException;
use App\Service\Nbp\NbpApi;
use App\Service\Nbp\NbpChfRateClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The answers NBP gives every request (404, errors, no connection) are checked in NbpGoldPriceClientTest; this checks
 * table C.
 */
final class NbpChfRateClientTest extends TestCase
{
    /** @var list<string> */
    private array $requestedUrls = [];

    public function testItAsksTableCForTheRangeAndKeepsTheBuyingRatesOldestFirst(): void
    {
        $client = $this->client(new MockResponse(self::table(
            '{"no":"235/C/NBP/2026","effectiveDate":"2026-12-03","bid":4.7461,"ask":4.8419},'
            .'{"no":"234/C/NBP/2026","effectiveDate":"2026-12-02","bid":4.7794,"ask":4.876}',
        )));

        $rates = $client->fetch(new \DateTimeImmutable('2026-12-02'), new \DateTimeImmutable('2026-12-03'));

        self::assertSame(
            ['https://api.nbp.pl/api/exchangerates/rates/c/chf/2026-12-02/2026-12-03/?format=json'],
            $this->requestedUrls,
        );
        self::assertSame(['2026-12-02' => '4.7794', '2026-12-03' => '4.7461'], $this->byDate($rates));
    }

    public function testARateIsRoundedNotTruncated(): void
    {
        // 4.5844 * 10000 is 45843.99999999999 in floating point.
        $client = $this->client(new MockResponse(self::table('{"effectiveDate":"2026-01-02","bid":4.5844,"ask":4.6}')));

        $rates = $client->fetch(new \DateTimeImmutable('2026-01-02'), new \DateTimeImmutable('2026-01-02'));

        self::assertSame(['2026-01-02' => '4.5844'], $this->byDate($rates));
    }

    public function testNoDataIsNoRateNotAnError(): void
    {
        $client = $this->client(new MockResponse('404 NotFound - Not Found - Brak danych', ['http_code' => 404]));

        $rates = $client->fetch(new \DateTimeImmutable('2026-11-28'), new \DateTimeImmutable('2026-11-29'));

        self::assertSame([], $rates);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unexpectedContents(): iterable
    {
        yield 'not a table' => ['["2026-12-03"]'];
        yield 'another currency' => ['{"table":"C","code":"EUR","rates":[]}'];
        yield 'a rate without a date' => [self::table('{"bid":4.7461}')];
        yield 'a date that is not a day' => [self::table('{"effectiveDate":"2026-02-30","bid":4.7461}')];
        yield 'a day outside the range' => [self::table('{"effectiveDate":"2026-12-05","bid":4.7461}')];
        yield 'no buying rate' => [self::table('{"effectiveDate":"2026-12-03","ask":4.8419}')];
        yield 'a buying rate of zero' => [self::table('{"effectiveDate":"2026-12-03","bid":0}')];
        yield 'a buying rate too large to store' => [self::table('{"effectiveDate":"2026-12-03","bid":100}')];
    }

    #[DataProvider('unexpectedContents')]
    public function testAnUnexpectedAnswerIsAFailureOfNbp(string $content): void
    {
        $client = $this->client(new MockResponse($content));

        $this->expectException(NbpUnavailableException::class);

        $client->fetch(new \DateTimeImmutable('2026-12-02'), new \DateTimeImmutable('2026-12-03'));
    }

    private static function table(string $rates): string
    {
        return '{"table":"C","currency":"frank szwajcarski","code":"CHF","rates":['.$rates.']}';
    }

    private function client(MockResponse $answer): NbpChfRateClient
    {
        $http = new MockHttpClient(function (string $method, string $url) use ($answer): MockResponse {
            $this->requestedUrls[] = $url;

            return $answer;
        }, 'https://api.nbp.pl');

        return new NbpChfRateClient(new NbpApi($http));
    }

    /**
     * @param list<NbpChfRate> $rates
     *
     * @return array<string, string>
     */
    private function byDate(array $rates): array
    {
        $result = [];
        foreach ($rates as $rate) {
            $result[$rate->getRateDate()->format('Y-m-d')] = $rate->getBidAsMoney()->toDecimalString();
        }

        return $result;
    }
}
