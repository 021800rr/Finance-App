<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\NbpChfRate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NbpChfRate>
 */
final class NbpChfRateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NbpChfRate::class);
    }

    /**
     * The newest day of the copy, null while the copy is empty.
     */
    public function findLastRateDate(): ?\DateTimeImmutable
    {
        /** @var string|null $date */
        $date = $this->getEntityManager()->getConnection()->fetchOne('SELECT MAX(rate_date) FROM nbp_chf_rate');

        return null === $date ? null : new \DateTimeImmutable($date);
    }

    /**
     * Stores the rates of one answer of NBP in one transaction: all of them or, if anything fails, none, so the next
     * fill never skips a day (see NbpGoldPriceRepository::addAll()).
     *
     * @param list<NbpChfRate> $rates
     */
    public function addAll(array $rates): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->wrapInTransaction(static function () use ($entityManager, $rates): void {
            foreach ($rates as $rate) {
                $entityManager->persist($rate);
            }
            $entityManager->flush();
        });
    }

    /**
     * Every day of the copy, oldest first.
     *
     * @return list<NbpChfRate>
     */
    public function findAllOldestFirst(): array
    {
        /** @var list<NbpChfRate> $rates */
        $rates = $this->createQueryBuilder('r')
            ->orderBy('r.rateDate', 'ASC')
            ->getQuery()
            ->getResult();

        return $rates;
    }
}
