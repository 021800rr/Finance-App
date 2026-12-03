<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\FixedExpenseResource;
use App\ApiResource\Input\FixedExpenseChangeInput;
use App\ApiResource\Input\FixedExpenseInput;
use App\Constant\Currencies;
use App\Entity\Currency;
use App\Entity\FixedExpense;
use App\Entity\Household;
use App\Repository\CurrencyRepository;
use App\Repository\FixedExpenseRepository;
use App\Repository\HouseholdRepository;
use App\Service\ContractorResolver;
use App\Util\OptionalText;
use App\ValueObject\Money;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * The resource validators refuse a missing or unknown record and an invalid value before this runs, so the checks in
 * the private methods below never fire through the API. They stay as a guard for direct calls, which the tests use.
 *
 * @implements ProcessorInterface<mixed, ?FixedExpenseResource>
 */
final readonly class FixedExpenseProcessor implements ProcessorInterface
{
    public function __construct(
        private FixedExpenseRepository $fixedExpenseRepository,
        private ContractorResolver $contractorResolver,
        private CurrencyRepository $currencyRepository,
        private HouseholdRepository $householdRepository,
        private EntityManagerInterface $entityManager,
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
    ): ?FixedExpenseResource {
        if ($operation instanceof Delete) {
            $this->fixedExpenseRepository->remove($this->loadExisting($uriVariables), flush: true);

            return null;
        }

        if (!$data instanceof FixedExpenseInput) {
            throw new \InvalidArgumentException('Expected instance of FixedExpenseInput.');
        }

        $existingFixedExpense = $operation instanceof Patch ? $this->loadExisting($uriVariables) : null;

        // A new fixed expense goes to the household in the address; a change moves it to the household it sends.
        $household = match (true) {
            null === $existingFixedExpense => $this->loadHousehold($uriVariables['householdId'] ?? null),
            $data instanceof FixedExpenseChangeInput => $this->loadHousehold($data->householdId),
            default => $existingFixedExpense->getHousehold(),
        };
        $day = $this->requireDay($data->day);
        $amountMinorUnits = $this->parseAmount($data->amount);
        $currency = $this->currencyRepository->findPlnOrThrow();

        try {
            // Include the resolver's contractor flush and the final expense flush in one transaction.
            /** @var FixedExpense $fixedExpense */
            $fixedExpense = $this->entityManager->wrapInTransaction(function () use (
                $existingFixedExpense,
                $data,
                $day,
                $amountMinorUnits,
                $currency,
                $household,
            ): FixedExpense {
                $fixedExpense = null === $existingFixedExpense
                    ? $this->create($data, $day, $amountMinorUnits, $currency, $household)
                    : $this->update($existingFixedExpense, $data, $day, $amountMinorUnits, $currency, $household);

                $this->fixedExpenseRepository->save($fixedExpense);

                return $fixedExpense;
            });
        } catch (\InvalidArgumentException $exception) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        }

        return FixedExpenseResource::fromEntity($fixedExpense);
    }

    private function create(
        FixedExpenseInput $data,
        int $day,
        int $amountMinorUnits,
        Currency $currency,
        Household $household,
    ): FixedExpense {
        $fixedExpense = new FixedExpense(
            $this->contractorResolver->resolve($data->contractorId, $data->contractorName),
            $day,
            $amountMinorUnits,
            $currency,
            $household,
        );
        $fixedExpense->setDescription(OptionalText::normalize($data->description));

        return $fixedExpense;
    }

    private function update(
        FixedExpense $fixedExpense,
        FixedExpenseInput $data,
        int $day,
        int $amountMinorUnits,
        Currency $currency,
        Household $household,
    ): FixedExpense {
        $contractor = $this->contractorResolver->resolveForUpdate(
            $data->contractorId,
            $data->contractorName,
            $fixedExpense->getContractor(),
        );

        $fixedExpense->setContractor($contractor);
        $fixedExpense->setDay($day);
        $fixedExpense->setAmount($amountMinorUnits);
        $fixedExpense->setCurrency($currency);
        $fixedExpense->setHousehold($household);
        $fixedExpense->setDescription(OptionalText::normalize($data->description));

        return $fixedExpense;
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    private function loadExisting(array $uriVariables): FixedExpense
    {
        $fixedExpense = $this->fixedExpenseRepository->findByIdOrNull($uriVariables['id'] ?? null);

        if (!$fixedExpense) {
            throw new NotFoundHttpException('Fixed expense not found.');
        }

        return $fixedExpense;
    }

    private function loadHousehold(mixed $householdId): Household
    {
        $household = $this->householdRepository->findByIdOrNull($householdId);

        if (!$household) {
            throw new UnprocessableEntityHttpException('Household not found.');
        }

        return $household;
    }

    private function requireDay(?int $day): int
    {
        if (null === $day) {
            throw new UnprocessableEntityHttpException('Day is required.');
        }

        return $day;
    }

    private function parseAmount(?string $amount): int
    {
        $trimmed = trim((string) $amount);
        if ('' === $trimmed) {
            throw new UnprocessableEntityHttpException('Amount is required.');
        }

        try {
            return Money::fromDecimalString($trimmed, Currencies::SETTLEMENT_CURRENCY_CODE)->getMinorUnits();
        } catch (\InvalidArgumentException $exception) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        }
    }
}
