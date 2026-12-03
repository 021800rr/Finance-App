<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\FixedExpensePlanResource;
use App\Exception\FixedExpensePlanningException;
use App\Exception\RecordNotFoundException;
use App\Repository\HouseholdRepository;
use App\Service\FixedExpensePlannerService;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * @implements ProcessorInterface<mixed, FixedExpensePlanResource>
 */
final readonly class FixedExpensePlanProcessor implements ProcessorInterface
{
    public function __construct(
        private FixedExpensePlannerService $planner,
        private HouseholdRepository $householdRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = [],
    ): FixedExpensePlanResource {
        $household = $this->householdRepository->findByIdOrNull($uriVariables['householdId'] ?? null);
        if (null === $household) {
            throw RecordNotFoundException::household()->asHttp();
        }

        try {
            $result = $this->planner->planNextMonth($household);
        } catch (FixedExpensePlanningException $exception) {
            // No usable main account, or a suspected duplicate: the request conflicts with the current state.
            throw new ConflictHttpException($exception->getMessage(), $exception);
        }

        return FixedExpensePlanResource::fromResult($result);
    }
}
