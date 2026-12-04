<?php

declare(strict_types=1);

namespace App\Tests\Service\Nbp;

use App\Entity\NbpGoldPrice;
use App\Exception\NbpUnavailableException;
use App\Service\Nbp\NbpApi;
use App\Service\Nbp\NbpGoldPriceClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class NbpGoldPriceClientTest extends TestCase
{
    /** @var list<string> */
    private array $requestedUrls = [];

    public function testItAsksNbpForTheRangeAndGivesThePricesOfAGramInGroszeOldestFirst(): void
    {
        $client = $this->client(new MockResponse(
            '[{"data":"2026-12-02","cena":477.97},{"data":"2026-12-01","cena":481.66},'
            .'{"data":"2026-11-30","cena":475.33}]',
        ));

        $prices = $client->fetch(new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-12-02'));

        self::assertSame(['https://api.nbp.pl/api/cenyzlota/2026-11-30/2026-12-02?format=json'], $this->requestedUrls);
        self::assertSame(
            ['2026-11-30' => '475.33', '2026-12-01' => '481.66', '2026-12-02' => '477.97'],
            $this->byDate($prices),
        );
    }

    public function testAPriceIsRoundedToTheGroszNotTruncated(): void
    {
        // 475.33 * 100 is 47532.99999999999 in floating point.
        $client = $this->client(
            new MockResponse('[{"data":"2026-11-30","cena":475.33},{"data":"2026-12-01","cena":512}]'),
        );

        $prices = $client->fetch(new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-12-01'));

        self::assertSame(
            [47533, 51200],
            array_map(
                static fn (NbpGoldPrice $price): int => $price->getPricePerGramAsMoney()->getMinorUnits(),
                $prices,
            ),
        );
    }

    public function testNoDataIsNoPriceNotAnError(): void
    {
        $client = $this->client(new MockResponse('404 NotFound - Not Found - Brak danych', ['http_code' => 404]));

        $prices = $client->fetch(new \DateTimeImmutable('2026-11-28'), new \DateTimeImmutable('2026-11-29'));

        self::assertSame([], $prices);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'a range NBP refuses' => [new MockResponse(
            '400 BadRequest - Przekroczony limit 367 dni / Limit of 367 days has been exceeded',
            ['http_code' => 400],
        )];
        yield 'an error of NBP' => [new MockResponse('', ['http_code' => 500])];
        yield 'no connection' => [new MockResponse([new \RuntimeException('Connection refused')])];
        yield 'not JSON' => [new MockResponse('<html>maintenance</html>')];
        yield 'not a list of prices' => [new MockResponse('["2026-11-30"]')];
        yield 'a price without a date' => [new MockResponse('[{"cena":475.33}]')];
        yield 'a date that is not a day' => [new MockResponse('[{"data":"2026-11-31","cena":475.33}]')];
        yield 'a day outside the range' => [new MockResponse('[{"data":"2026-12-05","cena":475.33}]')];
        yield 'a price that is not a number' => [new MockResponse('[{"data":"2026-11-30","cena":"475.33"}]')];
        yield 'a price of zero' => [new MockResponse('[{"data":"2026-11-30","cena":0}]')];
        yield 'a price too large to store' => [new MockResponse('[{"data":"2026-11-30","cena":1000000}]')];
    }

    #[DataProvider('failures')]
    public function testAnythingButPricesOrNoDataIsAFailureOfNbp(MockResponse $answer): void
    {
        $client = $this->client($answer);

        $this->expectException(NbpUnavailableException::class);

        $client->fetch(new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-12-02'));
    }

    private function client(MockResponse $answer): NbpGoldPriceClient
    {
        $http = new MockHttpClient(function (string $method, string $url) use ($answer): MockResponse {
            $this->requestedUrls[] = $url;

            return $answer;
        }, 'https://api.nbp.pl');

        return new NbpGoldPriceClient(new NbpApi($http));
    }

    /**
     * @param list<NbpGoldPrice> $prices
     *
     * @return array<string, string>
     */
    private function byDate(array $prices): array
    {
        $result = [];
        foreach ($prices as $price) {
            $result[$price->getPriceDate()->format('Y-m-d')] = $price->getPricePerGramAsMoney()->toDecimalString();
        }

        return $result;
    }
}
