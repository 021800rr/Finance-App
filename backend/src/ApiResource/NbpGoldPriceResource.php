<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Entity\NbpGoldPrice;
use App\State\NbpGoldPriceChartProvider;

/**
 * A day of the local copy of the NBP gold prices, as the chart of the gold prices draws it: the value of one troy
 * ounce of fine gold.
 */
#[ApiResource(
    shortName: 'NbpGoldPrice',
    description: 'The NBP gold price of a day, as the value of one troy ounce of fine gold in PLN.',
    operations: [
        new GetCollection(
            uriTemplate: '/nbp_gold_prices/chart',
            openapi: new OpenApiOperation(
                summary: 'Retrieves the NBP gold prices for the chart.',
                description: 'Every day of the local copy of the NBP gold prices, oldest first, no limit or '
                .'pagination. NBP publishes a price on working days only. The copy is filled by '
                .'POST /api/nbp_gold_prices/sync.',
                security: [['JWT' => []]],
            ),
            paginationEnabled: false,
            provider: NbpGoldPriceChartProvider::class,
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
final readonly class NbpGoldPriceResource
{
    public function __construct(
        #[ApiProperty(description: 'Price date, format YYYY-MM-DD.', required: true, example: '2026-11-02')]
        public string $priceDate,
        #[ApiProperty(
            description: 'Value of one troy ounce (31.1034768 g) of fine gold in PLN as a decimal string: the NBP '
            .'price of a gram times the grams of an ounce, rounded half up to the grosz.',
            required: true,
            example: '15934.12',
        )]
        public string $pricePerOunce,
    ) {
    }

    public static function fromEntity(NbpGoldPrice $price): self
    {
        return new self(
            priceDate: $price->getPriceDate()->format('Y-m-d'),
            pricePerOunce: $price->getPricePerOunceAsMoney()->toDecimalString(),
        );
    }
}
