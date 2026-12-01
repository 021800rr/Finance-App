<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use Doctrine\ORM\Mapping as ORM;

trait TimestampTrait
{
    #[ORM\Column(
        type: 'datetime_immutable',
        insertable: false,
        options: ['default' => 'CURRENT_TIMESTAMP'],
        generated: 'INSERT'
    )]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(
        type: 'datetime_immutable',
        insertable: false,
        updatable: false,
        options: ['default' => 'CURRENT_TIMESTAMP'],
        generated: 'ALWAYS'
    )]
    private \DateTimeImmutable $updatedAt;
}
