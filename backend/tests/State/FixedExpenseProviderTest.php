<?php

declare(strict_types=1);

namespace App\Tests\State;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\ApiResource\FixedExpenseResource;
use App\ApiResource\Input\FixedExpenseChangeInput;
use App\State\FixedExpenseProvider;
use App\Tests\DatabaseTestTrait;
use App\Tests\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class FixedExpenseProviderTest extends KernelTestCase
{
    use DatabaseTestTrait;
    use TestDataTrait;

    private FixedExpenseProvider $provider;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->initEntityManager($kernel);

        /** @var FixedExpenseProvider $provider */
        $provider = self::getContainer()->get(FixedExpenseProvider::class);
        $this->provider = $provider;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->closeEntityManager();
    }

    public function testProvideReturnsResourceForExistingId(): void
    {
        $fixedExpense = $this->createFixedExpense(day: 10, amount: -20000);

        $result = $this->provider->provide(new Get(), ['id' => $fixedExpense->getId()]);

        self::assertInstanceOf(FixedExpenseResource::class, $result);
        self::assertSame($fixedExpense->getId(), $result->id);
        self::assertSame(10, $result->day);
    }

    public function testProvideGivesPatchTheCurrentValuesToLayTheRequestOver(): void
    {
        $household = $this->household(ownFunds: false);
        $fixedExpense = $this->createFixedExpense(day: 10, amount: -20000, household: $household);

        $result = $this->provider->provide(new Patch(), ['id' => $fixedExpense->getId()]);

        self::assertInstanceOf(FixedExpenseChangeInput::class, $result);
        self::assertSame($fixedExpense->getId(), $result->id);
        self::assertSame(10, $result->day);
        self::assertSame('-200.00', $result->amount);
        // A change without householdId keeps the household it has.
        self::assertSame($household->getId(), $result->householdId);
    }

    public function testProvideThrowsNotFoundForNonExistentId(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Fixed expense not found.');

        $this->provider->provide(new Get(), ['id' => 999999999]);
    }

    public function testProvideCollectionOrdersByDayAscendingThenIdDescending(): void
    {
        $dayTenFirst = $this->createFixedExpense(day: 10, amount: -10000);
        $dayFive = $this->createFixedExpense(day: 5, amount: -5000);
        $dayTenSecond = $this->createFixedExpense(day: 10, amount: -30000);

        /** @var list<FixedExpenseResource> $result */
        $result = $this->provider->provide(new GetCollection(), ['householdId' => $this->household()->getId()]);

        $ids = array_map(static fn (FixedExpenseResource $r): int => $r->id, $result);

        $positionOfDayFive = array_search($dayFive->getId(), $ids, true);
        $positionOfDayTenFirst = array_search($dayTenFirst->getId(), $ids, true);
        $positionOfDayTenSecond = array_search($dayTenSecond->getId(), $ids, true);

        self::assertIsInt($positionOfDayFive);
        self::assertIsInt($positionOfDayTenFirst);
        self::assertIsInt($positionOfDayTenSecond);

        // Day 5 sorts before day 10.
        self::assertLessThan($positionOfDayTenFirst, $positionOfDayFive);
        // Within day 10, the later-created (higher id) expense sorts first.
        self::assertLessThan($positionOfDayTenFirst, $positionOfDayTenSecond);
    }

    public function testProvideCollectionHasOnlyTheFixedExpensesOfTheHousehold(): void
    {
        $ours = $this->createFixedExpense();
        $household = $this->household(ownFunds: false);
        $theirs = $this->createFixedExpense(household: $household);

        /** @var list<FixedExpenseResource> $result */
        $result = $this->provider->provide(new GetCollection(), ['householdId' => $household->getId()]);

        self::assertSame([$theirs->getId()], array_map(static fn (FixedExpenseResource $r): int => $r->id, $result));
        self::assertNotSame($ours->getHousehold()->getId(), $household->getId());
    }

    public function testProvideGivesANewFixedExpenseNothingToLayTheRequestOver(): void
    {
        self::assertNull($this->provider->provide(new Post(), ['householdId' => $this->household()->getId()]));
    }

    public function testProvideThrowsNotFoundForAHouseholdThatDoesNotExist(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Household not found.');

        $this->provider->provide(new GetCollection(), ['householdId' => 999999999]);
    }

    public function testProvideThrowsNotFoundForANewFixedExpenseInAHouseholdThatDoesNotExist(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->provider->provide(new Post(), ['householdId' => 999999999]);
    }
}
