<?php

declare(strict_types=1);

namespace App\Repository;

use App\Constant\Currencies;
use App\Entity\Bank;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Bank> */
final class BankRepository extends ServiceEntityRepository
{
    /** @use FindsByIdOrNullTrait<Bank> */
    use FindsByIdOrNullTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Bank::class);
    }

    public function hasVisibleForeignCurrencyAccount(Bank $bank): bool
    {
        return null !== $this->createWithVisibleForeignCurrencyAccountQueryBuilder()
            ->andWhere('b = :bank')
            ->setParameter('bank', $bank)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The banks with a visible account in the currency, by id.
     *
     * @return list<Bank>
     */
    public function findWithVisibleAccountIn(string $currencyCode): array
    {
        /** @var list<Bank> $banks */
        $banks = $this->createQueryBuilder('b')
            ->join('b.accounts', 'a')
            ->where('a.hidden = false')
            ->andWhere('IDENTITY(a.currency) = :currency')
            ->setParameter('currency', $currencyCode)
            ->distinct()
            ->orderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $banks;
    }

    private function createWithVisibleForeignCurrencyAccountQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('b')
            ->join('b.accounts', 'a')
            ->join('a.currency', 'c')
            ->where('a.hidden = false')
            ->andWhere('c.code != :settlementCurrency')
            ->setParameter('settlementCurrency', Currencies::SETTLEMENT_CURRENCY_CODE)
            ->distinct();
    }
}
