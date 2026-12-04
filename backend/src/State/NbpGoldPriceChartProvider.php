<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\NbpGoldPriceResource;
use App\Repository\NbpGoldPriceRepository;

/**
 * @implements ProviderInterface<NbpGoldPriceResource>
 */
final readonly class NbpGoldPriceChartProvider implements ProviderInterface
{
    public function __construct(private NbpGoldPriceRepository $repository)
    {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return list<NbpGoldPriceResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        return array_map(NbpGoldPriceResource::fromEntity(...), $this->repository->findAllOldestFirst());
    }
}
