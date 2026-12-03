<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use App\Service\FixedExpensePlanResult;
use App\State\FixedExpensePlanProcessor;

#[ApiResource(
    shortName: 'FixedExpensePlan',
    description: 'Planning of the fixed expenses of a household for the next month. Mirrors the "Plan next month" '
    .'button of the "Fixed expenses" page.',
    operations: [
        new Post(
            uriTemplate: '/households/{householdId}/fixed_expenses/plan{._format}',
            uriVariables: ['householdId'],
            // 200 with the result, not 201: it creates several operations, no one resource a Location could name
            // (RFC 9110, sections 9.3.3 and 15.3.2).
            status: 200,
            openapi: new OpenApiOperation(
                responses: ['404' => new OpenApiResponse(description: 'The household does not exist.')],
                security: [['JWT' => []]],
            ),
            description: 'Creates one operation on the main account of the household for every fixed expense of the '
            .'household, dated in the next calendar month. Takes no request body. Responds with 404 when the '
            .'household does not exist, and with 409 when the household has no main account, when its main account '
            .'is hidden or in another currency, or when a matching operation already exists (nothing is created '
            .'then).',
            input: false,
            // Nothing to load before the processor: it looks the household up itself.
            read: false,
            processor: FixedExpensePlanProcessor::class,
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
final readonly class FixedExpensePlanResource
{
    public function __construct(
        #[ApiProperty(
            description: 'Id of the main account of the household the operations were created on.',
            writable: false,
            required: true,
            example: 1,
        )]
        public int $accountId,
        #[ApiProperty(
            description: 'Planned month, format YYYY-MM.',
            writable: false,
            required: true,
            example: '2026-11',
        )]
        public string $month,
        #[ApiProperty(description: 'Number of operations created.', writable: false, required: true, example: 5)]
        public int $createdCount,
    ) {
    }

    public static function fromResult(FixedExpensePlanResult $result): self
    {
        return new self($result->accountId, $result->month->format('Y-m'), $result->createdCount);
    }
}
