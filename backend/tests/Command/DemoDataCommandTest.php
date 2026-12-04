<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\DemoDataCommand;
use App\Entity\GoldAsset;
use App\Entity\GoldForm;
use App\Service\Demo\DemoMarketData;
use App\Tests\DatabaseTestTrait;
use App\Tests\Util\MockNbpResponses;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DemoDataCommandTest extends KernelTestCase
{
    use DatabaseTestTrait;

    private MockNbpResponses $nbp;

    protected function setUp(): void
    {
        $this->initEntityManager(self::bootKernel());
        $nbp = self::getContainer()->get(MockNbpResponses::class);
        self::assertInstanceOf(MockNbpResponses::class, $nbp);
        $this->nbp = $nbp;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->closeEntityManager();
    }

    public function testItRefusesOutsideDev(): void
    {
        $command = self::getContainer()->get(DemoDataCommand::class);
        self::assertInstanceOf(DemoDataCommand::class, $command);
        $tester = new CommandTester($command);

        $tester->execute([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('dev environment only, not in "test"', $tester->getDisplay());
        self::assertSame([], $this->nbp->requestedUrls);
    }

    public function testInDevItSaysHowManyEntriesItStored(): void
    {
        $form = $this->em()->getRepository(GoldForm::class)->findOneBy(['name' => 'sztabka']);
        self::assertNotNull($form);
        $this->em()->persist(new GoldAsset($form, 10000, 'Bar 1oz'));
        $this->em()->flush();
        // The copies end the day before yesterday, and NBP has nothing for yesterday.
        $this->em()->getConnection()->executeStatement(
            'INSERT INTO nbp_gold_price (price_date, price_per_gram_minor_units) VALUES (CURRENT_DATE - 2, 47000)',
        );
        $this->em()->getConnection()->executeStatement(
            'INSERT INTO nbp_chf_rate (rate_date, bid_minor_units) VALUES (CURRENT_DATE - 2, 46000)',
        );
        $this->nbp->queue(
            new MockResponse('404 NotFound - Not Found - Brak danych', ['http_code' => 404]),
            new MockResponse('404 NotFound - Not Found - Brak danych', ['http_code' => 404]),
        );
        $tester = new CommandTester($this->devCommand());

        $tester->execute([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        // one entry per bank with a CHF account (Bank1, Bank4) and per gold asset
        self::assertStringContainsString('Stored 2 CHF rates and 1 gold prices.', $tester->getDisplay());
    }

    public function testInDevAFailureOfNbpIsOnlyAWarning(): void
    {
        $this->nbp->queue(new MockResponse('', ['http_code' => 503]));
        $tester = new CommandTester($this->devCommand());

        $tester->execute([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('NBP did not answer, the data stay as they were', $tester->getDisplay());
    }

    private function devCommand(): DemoDataCommand
    {
        $demoMarketData = self::getContainer()->get(DemoMarketData::class);
        self::assertInstanceOf(DemoMarketData::class, $demoMarketData);

        return new DemoDataCommand($demoMarketData, 'dev');
    }
}
