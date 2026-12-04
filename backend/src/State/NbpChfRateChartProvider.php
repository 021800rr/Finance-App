<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\NbpChfRateResource;
use App\Repository\NbpChfRateRepository;

/**
 * @implements ProviderInterface<NbpChfRateResource>
 */
final readonly class NbpChfRateChartProvider implements ProviderInterface
{
    public function __construct(private NbpChfRateRepository $repository)
    {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return list<NbpChfRateResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        return array_map(NbpChfRateResource::fromEntity(...), $this->repository->findAllOldestFirst());
    }
}
