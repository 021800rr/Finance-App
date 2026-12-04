<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use App\Service\Nbp\NbpSyncResult;
use App\Service\Nbp\NbpSyncStatus;
use App\State\NbpChfRateSyncProcessor;

#[ApiResource(
    shortName: 'NbpChfRateSync',
    description: 'Filling of the local copy of the NBP buying rate of CHF. The front sends it when the app is opened, '
    .'at most once a day.',
    operations: [
        new Post(
            uriTemplate: '/nbp_chf_rates/sync{._format}',
            // 200 with the result, not 201: it stores any number of rates, or none, no one resource a Location could
            // name (RFC 9110, sections 9.3.3 and 15.3.2).
            status: 200,
            openapi: new OpenApiOperation(
                responses: ['502' => new OpenApiResponse(
                    description: 'NBP did not give the rates: no connection, an error or an unexpected answer '
                    .'(type http.bad_gateway). The rates stored before stay; the next request goes on from there.',
                )],
                security: [['JWT' => []]],
            ),
            description: 'Fetches from NBP (table C, the buying rate "bid") the rates of CHF of every day from the day '
            .'after the newest stored one (at first 2026-01-24) to yesterday and stores them. Takes no request body. '
            .'Only one request fills the copy at a time: another one answers "in_progress" at once, without fetching '
            .'anything.',
            input: false,
            read: false,
            processor: NbpChfRateSyncProcessor::class,
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
final readonly class NbpChfRateSyncResource
{
    public function __construct(
        #[ApiProperty(
            description: NbpSyncStatus::API_DESCRIPTION,
            writable: false,
            required: true,
            // The schema replaces the generated one, so it carries the description again, and the list of values.
            schema: [
                'type' => 'string',
                'enum' => NbpSyncStatus::API_VALUES,
                'description' => NbpSyncStatus::API_DESCRIPTION,
                'example' => 'updated',
            ],
        )]
        public string $status,
        #[ApiProperty(
            description: 'Number of rates stored; 0 unless the status is "updated".',
            writable: false,
            required: true,
            example: 3,
        )]
        public int $addedCount,
    ) {
    }

    public static function fromResult(NbpSyncResult $result): self
    {
        return new self($result->status->value, $result->addedCount);
    }
}
