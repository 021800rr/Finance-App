<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\FixedExpense;
use App\Repository\FixedExpenseRepository;
use App\Tests\DatabaseTestTrait;
use App\Tests\TestDataTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FixedExpenseRepositoryTest extends KernelTestCase
{
    use DatabaseTestTrait;
    use TestDataTrait;

    private FixedExpenseRepository $repository;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->initEntityManager($kernel);

        /** @var FixedExpenseRepository $repository */
        $repository = $this->em()->getRepository(FixedExpense::class);
        $this->repository = $repository;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->closeEntityManager();
    }

    public function testFindByHouseholdOrderedSortsByDayAscending(): void
    {
        $this->createFixedExpense(28, -100);
        $this->createFixedExpense(1, -200);
        $this->createFixedExpense(15, -300);

        $result = $this->repository->findByHouseholdOrdered($this->household());

        self::assertSame([1, 15, 28], array_map(static fn (FixedExpense $fe): int => $fe->getDay(), $result));
    }

    public function testFindByHouseholdOrderedSortsBySameDayByIdDescending(): void
    {
        $first = $this->createFixedExpense(10, -100);
        $second = $this->createFixedExpense(10, -200);

        $result = $this->repository->findByHouseholdOrdered($this->household());

        self::assertSame(
            [$second->getId(), $first->getId()],
            array_map(static fn (FixedExpense $fe): int => $fe->getId(), $result),
        );
    }

    public function testFindByHouseholdOrderedReturnsOnlyTheExpensesOfTheHousehold(): void
    {
        $own = $this->createFixedExpense(5, -100);
        $other = $this->createFixedExpense(5, -200, household: $this->household(ownFunds: false));

        self::assertSame(
            [$own->getId()],
            array_map(static fn (FixedExpense $fe): int => $fe->getId(), $this->repository->findByHouseholdOrdered(
                $this->household(),
            )),
        );
        self::assertSame(
            [$other->getId()],
            array_map(static fn (FixedExpense $fe): int => $fe->getId(), $this->repository->findByHouseholdOrdered(
                $this->household(ownFunds: false),
            )),
        );
    }

    public function testFindByHouseholdOrderedReturnsEmptyArrayWhenTheHouseholdHasNoExpenses(): void
    {
        $this->createFixedExpense(5, -150);

        $result = $this->repository->findByHouseholdOrdered($this->household(ownFunds: false));

        self::assertSame([], $result);
    }

    public function testFindByHouseholdOrderedIncludesContractor(): void
    {
        $expense = $this->createFixedExpense(5, -150);

        $result = $this->repository->findByHouseholdOrdered($this->household());

        self::assertSame($expense->getContractor()->getId(), $result[0]->getContractor()->getId());
    }
}
