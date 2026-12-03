<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Account;
use App\Entity\Household;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Account>
 */
final class AccountRepository extends ServiceEntityRepository
{
    /** @use FindsByIdOrNullTrait<Account> */
    use FindsByIdOrNullTrait;
    use SaveRemoveTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Account::class);
    }

    public function createOrderedForSelectQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->addSelect('CASE WHEN a.sortOrder IS NULL THEN 1 ELSE 0 END AS HIDDEN sortOrderIsNull')
            ->orderBy('sortOrderIsNull', 'ASC')
            ->addOrderBy('a.sortOrder', 'ASC')
            ->addOrderBy('a.accountNumber', 'ASC');
    }

    /**
     * The main account of a household: the account its fixed expenses are planned on (see
     * FixedExpensePlannerService). A household has at most one (enforced by the uniq_account_main_per_household
     * partial unique index) — null until one of its accounts has been marked main via setAsMainAccount().
     */
    public function findMain(Household $household): ?Account
    {
        return $this->findOneBy(['isMain' => true, 'household' => $household]);
    }

    /**
     * Like findMain(), but holds a row lock until the surrounding transaction ends (Doctrine requires one):
     * another caller waits here, and then sees everything this transaction has committed.
     */
    public function findMainForUpdate(Household $household): ?Account
    {
        /** @var Account|null $account */
        $account = $this->createQueryBuilder('a')
            ->where('a.isMain = true')
            ->andWhere('a.household = :household')
            ->setParameter('household', $household)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        return $account;
    }

    /**
     * Marks $account as the main account of its household, unsetting the
     * previous main account of the same household (if any) in the same
     * transaction; the main accounts of other households stay. This is the
     * only place that should ever set Account::isMain to true — do not call
     * $account->setMain(true) directly anywhere else, or two accounts of a
     * household could briefly (or, if a flush is skipped, permanently) both
     * claim to be main.
     *
     * Deliberately two flushes, not one: uniq_account_main_per_household is a plain
     * (non-deferrable) unique index, so it's checked after each statement,
     * not at COMMIT. In a single flush, Doctrine's write ordering between
     * the two UPDATEs isn't something this code controls, and it can emit
     * "set new account main" before "unset previous main", which the
     * database then rejects as a duplicate — confirmed by actually running
     * this against Postgres, not just reasoned about. Unsetting the
     * previous main account first and flushing immediately guarantees that
     * UPDATE lands before the one that sets the new main account, so the
     * constraint is never briefly violated.
     */
    public function setAsMainAccount(Account $account): void
    {
        $entityManager = $this->getEntityManager();

        $entityManager->wrapInTransaction(function () use ($entityManager, $account): void {
            $previousMain = $this->findMain($account->getHousehold());
            if (null !== $previousMain && $previousMain->getId() !== $account->getId()) {
                $previousMain->setMain(false);
                $entityManager->flush();
            }

            $account->setMain(true);
            $entityManager->flush();
        });
    }
}
