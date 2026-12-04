<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Entity\NbpChfRate;
use App\State\NbpChfRateChartProvider;

/**
 * A day of the local copy of the NBP buying rate of CHF, as the chart of the exchange rates draws it.
 */
#[ApiResource(
    shortName: 'NbpChfRate',
    description: 'The NBP buying rate of CHF of a day (table C, "bid"), in PLN for 1 CHF.',
    operations: [
        new GetCollection(
            uriTemplate: '/nbp_chf_rates/chart',
            openapi: new OpenApiOperation(
                summary: 'Retrieves the NBP buying rates of CHF for the chart.',
                description: 'Every day of the local copy of the NBP buying rate of CHF, oldest first, no limit or '
                .'pagination. NBP publishes a rate on working days only. The copy is filled by '
                .'POST /api/nbp_chf_rates/sync.',
                security: [['JWT' => []]],
            ),
            paginationEnabled: false,
            provider: NbpChfRateChartProvider::class,
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
final readonly class NbpChfRateResource
{
    public function __construct(
        #[ApiProperty(description: 'Rate date, format YYYY-MM-DD.', required: true, example: '2026-12-03')]
        public string $rateDate,
        #[ApiProperty(
            description: 'The buying rate: PLN for 1 CHF, as a decimal string with 4 decimal places.',
            required: true,
            example: '4.7461',
        )]
        public string $bid,
    ) {
    }

    public static function fromEntity(NbpChfRate $rate): self
    {
        return new self(
            rateDate: $rate->getRateDate()->format('Y-m-d'),
            bid: $rate->getBidAsMoney()->toDecimalString(),
        );
    }
}
