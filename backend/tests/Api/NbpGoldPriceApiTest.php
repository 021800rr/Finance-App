<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\NbpGoldPrice;
use App\Tests\DatabaseTestTrait;
use App\Tests\JwtTrait;
use App\Tests\Util\MockNbpResponses;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class NbpGoldPriceApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use JwtTrait;
    use ReadsJsonTrait;

    private KernelBrowser $client;

    private MockNbpResponses $nbp;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for every request of a test: the answers of NBP queued below live in its container, and the
        // login of JwtTrait is a request of its own, after which a new kernel would start with an empty queue.
        $this->client->disableReboot();
        $this->initEntityManager($this->client->getKernel());
        $nbp = self::getContainer()->get(MockNbpResponses::class);
        self::assertInstanceOf(MockNbpResponses::class, $nbp);
        $this->nbp = $nbp;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->closeEntityManager();
    }

    public function testSyncRequiresAuthentication(): void
    {
        $this->client->request('POST', '/api/nbp_gold_prices/sync');

        self::assertResponseStatusCodeSame(401);
        self::assertSame([], $this->nbp->requestedUrls);
    }

    public function testSyncStoresWhatNbpHasUpToYesterdayAndSaysHowMany(): void
    {
        // The copy ends three days ago, so the request asks for the last two days, whatever day the test runs on.
        $this->store($this->daysAgo(3), 47000);
        $this->nbp->queue(new MockResponse(sprintf(
            '[{"data":"%s","cena":481.66},{"data":"%s","cena":475.33}]',
            $this->daysAgo(2),
            $this->daysAgo(1),
        )));

        $this->client->request('POST', '/api/nbp_gold_prices/sync', server: $this->authHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertResponseNotHasHeader('Location');
        self::assertSame(
            [sprintf('https://api.nbp.pl/api/cenyzlota/%s/%s?format=json', $this->daysAgo(2), $this->daysAgo(1))],
            $this->nbp->requestedUrls,
        );
        $data = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame(['status' => 'updated', 'addedCount' => 2], $data);
        self::assertSame(3, $this->em()->getRepository(NbpGoldPrice::class)->count());
    }

    public function testSyncOfACopyThatEndsYesterdayAsksNbpNothing(): void
    {
        $this->store($this->daysAgo(1), 47000);

        $this->client->request('POST', '/api/nbp_gold_prices/sync', server: $this->authHeaders());

        self::assertResponseStatusCodeSame(200);
        $data = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame(['status' => 'up_to_date', 'addedCount' => 0], $data);
        self::assertSame([], $this->nbp->requestedUrls);
    }

    public function testAFailureOfNbpIsABadGatewayThatNamesNothingOfItsCause(): void
    {
        $this->store($this->daysAgo(3), 47000);
        $this->nbp->queue(new MockResponse('', ['http_code' => 500]));

        $this->client->request('POST', '/api/nbp_gold_prices/sync', server: $this->authHeaders());

        self::assertResponseStatusCodeSame(502);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $problem = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame('urn:finance-app:problem:http.bad_gateway', $problem['type'] ?? null);
        self::assertSame('Bad Gateway', $problem['detail'] ?? null);
    }

    public function testChartGivesTheValueOfAnOunceForEveryDayOldestFirst(): void
    {
        $this->store('2026-12-02', 47797);
        $this->store('2026-11-30', 47533);

        $this->client->request('GET', '/api/nbp_gold_prices/chart', server: $this->authHeaders());

        self::assertResponseIsSuccessful();
        // 475.33 * 31.1034768 = 14784.415627344, 477.97 * 31.1034768 = 14866.528806096.
        self::assertSame([
            ['priceDate' => '2026-11-30', 'pricePerOunce' => '14784.42'],
            ['priceDate' => '2026-12-02', 'pricePerOunce' => '14866.53'],
        ], self::decodeList((string) $this->client->getResponse()->getContent()));
    }

    public function testChartRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/nbp_gold_prices/chart');

        self::assertResponseStatusCodeSame(401);
    }

    public function testOpenApiDocumentsTheSyncWithItsBadGatewayAndTheChart(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi');
        self::assertResponseIsSuccessful();
        $paths = self::objectAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'paths');

        $sync = self::objectAt($paths, '/api/nbp_gold_prices/sync', 'post');
        self::assertArrayHasKey('200', self::objectAt($sync, 'responses'));
        self::assertArrayHasKey('502', self::objectAt($sync, 'responses'));
        self::assertArrayNotHasKey('requestBody', $sync);
        self::assertStringContainsString('in_progress', self::stringAt($sync, 'description'));

        $chart = self::objectAt($paths, '/api/nbp_gold_prices/chart', 'get');
        self::assertSame(['NbpGoldPrice'], $chart['tags']);
    }

    private function store(string $date, int $pricePerGram): void
    {
        $this->em()->persist(new NbpGoldPrice(new \DateTimeImmutable($date), $pricePerGram));
        $this->em()->flush();
    }

    private function daysAgo(int $days): string
    {
        return new \DateTimeImmutable('today')->modify(sprintf('-%d days', $days))->format('Y-m-d');
    }
}
