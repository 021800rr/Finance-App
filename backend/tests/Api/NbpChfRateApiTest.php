<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\NbpChfRate;
use App\Tests\DatabaseTestTrait;
use App\Tests\JwtTrait;
use App\Tests\Util\MockNbpResponses;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class NbpChfRateApiTest extends WebTestCase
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
        $this->client->request('POST', '/api/nbp_chf_rates/sync');

        self::assertResponseStatusCodeSame(401);
        self::assertSame([], $this->nbp->requestedUrls);
    }

    public function testSyncStoresTheBuyingRatesUpToYesterdayAndSaysHowMany(): void
    {
        // The copy ends three days ago, so the request asks for the last two days, whatever day the test runs on.
        $this->store($this->daysAgo(3), 47000);
        $this->nbp->queue(new MockResponse(sprintf(
            '{"table":"C","code":"CHF","rates":[{"effectiveDate":"%s","bid":4.7794,"ask":4.876},'
            .'{"effectiveDate":"%s","bid":4.7461,"ask":4.8419}]}',
            $this->daysAgo(2),
            $this->daysAgo(1),
        )));

        $this->client->request('POST', '/api/nbp_chf_rates/sync', server: $this->authHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertSame([sprintf(
            'https://api.nbp.pl/api/exchangerates/rates/c/chf/%s/%s/?format=json',
            $this->daysAgo(2),
            $this->daysAgo(1),
        )], $this->nbp->requestedUrls);
        $data = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame(['status' => 'updated', 'addedCount' => 2], $data);
        self::assertSame(3, $this->em()->getRepository(NbpChfRate::class)->count());
    }

    public function testAFailureOfNbpIsABadGateway(): void
    {
        $this->store($this->daysAgo(3), 47000);
        $this->nbp->queue(new MockResponse('', ['http_code' => 503]));

        $this->client->request('POST', '/api/nbp_chf_rates/sync', server: $this->authHeaders());

        self::assertResponseStatusCodeSame(502);
        $problem = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame('urn:finance-app:problem:http.bad_gateway', $problem['type'] ?? null);
    }

    public function testChartGivesTheBuyingRateOfEveryDayOldestFirst(): void
    {
        $this->store('2026-12-03', 47461);
        $this->store('2026-12-02', 47794);

        $this->client->request('GET', '/api/nbp_chf_rates/chart', server: $this->authHeaders());

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['rateDate' => '2026-12-02', 'bid' => '4.7794'],
            ['rateDate' => '2026-12-03', 'bid' => '4.7461'],
        ], self::decodeList((string) $this->client->getResponse()->getContent()));
    }

    public function testChartRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/nbp_chf_rates/chart');

        self::assertResponseStatusCodeSame(401);
    }

    public function testOpenApiDocumentsTheSyncWithItsBadGatewayAndTheChart(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi');
        self::assertResponseIsSuccessful();
        $paths = self::objectAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'paths');

        $sync = self::objectAt($paths, '/api/nbp_chf_rates/sync', 'post');
        self::assertArrayHasKey('502', self::objectAt($sync, 'responses'));
        self::assertArrayNotHasKey('requestBody', $sync);
        self::assertSame(['NbpChfRate'], self::objectAt($paths, '/api/nbp_chf_rates/chart', 'get')['tags']);
    }

    private function store(string $date, int $bid): void
    {
        $this->em()->persist(new NbpChfRate(new \DateTimeImmutable($date), $bid));
        $this->em()->flush();
    }

    private function daysAgo(int $days): string
    {
        return new \DateTimeImmutable('today')->modify(sprintf('-%d days', $days))->format('Y-m-d');
    }
}
