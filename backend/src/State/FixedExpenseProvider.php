<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\FixedExpenseResource;
use App\ApiResource\Input\FixedExpenseChangeInput;
use App\Exception\RecordNotFoundException;
use App\Repository\FixedExpenseRepository;
use App\Repository\HouseholdRepository;

/**
 * @implements ProviderInterface<FixedExpenseResource|FixedExpenseChangeInput>
 */
final readonly class FixedExpenseProvider implements ProviderInterface
{
    public function __construct(
        private FixedExpenseRepository $fixedExpenseRepository,
        private HouseholdRepository $householdRepository,
    ) {
    }

    /**
     * GET answers with FixedExpenseResource. PATCH and DELETE get the current values as FixedExpenseChangeInput: PATCH
     * lays the request over them (what it leaves out stays), and the processor reads the record they belong to.
     * Under /households/{householdId}: GET lists the fixed expenses of the household, and POST gets nothing (the
     * request body is the new fixed expense); both answer 404 when the household does not exist.
     *
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return FixedExpenseResource|FixedExpenseChangeInput|list<FixedExpenseResource>|null
     */
    public function provide(
        Operation $operation,
        array $uriVariables = [],
        array $context = [],
    ): FixedExpenseResource|FixedExpenseChangeInput|array|null {
        if (isset($uriVariables['id'])) {
            $fixedExpense = $this->fixedExpenseRepository->findByIdOrNull($uriVariables['id']);

            if (!$fixedExpense) {
                throw RecordNotFoundException::fixedExpense()->asHttp();
            }

            return $operation instanceof Get
                ? FixedExpenseResource::fromEntity($fixedExpense)
                : FixedExpenseChangeInput::fromEntity($fixedExpense);
        }

        $household = $this->householdRepository->findByIdOrNull($uriVariables['householdId'] ?? null);
        if (!$household) {
            throw RecordNotFoundException::household()->asHttp();
        }

        if ($operation instanceof Post) {
            return null;
        }

        $fixedExpenses = $this->fixedExpenseRepository->findByHouseholdOrdered($household);

        return array_values(array_map(FixedExpenseResource::fromEntity(...), $fixedExpenses));
    }
}
