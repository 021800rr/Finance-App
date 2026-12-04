<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\NbpGoldPrice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NbpGoldPrice>
 */
final class NbpGoldPriceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NbpGoldPrice::class);
    }

    /**
     * The newest day of the copy, null while the copy is empty.
     */
    public function findLastPriceDate(): ?\DateTimeImmutable
    {
        /** @var string|null $date */
        $date = $this->getEntityManager()->getConnection()->fetchOne('SELECT MAX(price_date) FROM nbp_gold_price');

        return null === $date ? null : new \DateTimeImmutable($date);
    }

    /**
     * Stores the prices of one answer of NBP in one transaction: all of them or, if anything fails, none. The copy
     * then always ends at a whole answer, and the next fill starts right after it, so no day in between is ever
     * skipped.
     *
     * @param list<NbpGoldPrice> $prices
     */
    public function addAll(array $prices): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->wrapInTransaction(static function () use ($entityManager, $prices): void {
            foreach ($prices as $price) {
                $entityManager->persist($price);
            }
            $entityManager->flush();
        });
    }

    /**
     * Every day of the copy, oldest first.
     *
     * @return list<NbpGoldPrice>
     */
    public function findAllOldestFirst(): array
    {
        /** @var list<NbpGoldPrice> $prices */
        $prices = $this->createQueryBuilder('p')
            ->orderBy('p.priceDate', 'ASC')
            ->getQuery()
            ->getResult();

        return $prices;
    }
}
