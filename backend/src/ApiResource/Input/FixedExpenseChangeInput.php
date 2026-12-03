<?php

declare(strict_types=1);

namespace App\ApiResource\Input;

use ApiPlatform\Metadata\ApiProperty;
use App\Entity\FixedExpense;
use App\Entity\Household;
use App\Validator\RecordExists;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What a client sends to change a fixed expense (PATCH): what a new one can send, and the household, which moves the
 * fixed expense to another household. The address of the fixed expense stays the same.
 */
final class FixedExpenseChangeInput extends FixedExpenseInput
{
    #[ApiProperty(
        description: 'Id of the household the fixed expense belongs to. Leave it out to keep the household; another '
        .'household moves the fixed expense there.',
        example: 1,
    )]
    #[Assert\NotNull(message: 'fixed_expense.household_required')]
    #[RecordExists(Household::class, message: 'household.not_found')]
    public ?int $householdId = null;

    /**
     * The current values of a fixed expense, for PATCH to lay the request over: what the request leaves out stays.
     */
    public static function fromEntity(FixedExpense $fixedExpense): self
    {
        $input = new self();
        $input->id = $fixedExpense->getId();
        $input->householdId = $fixedExpense->getHousehold()->getId();
        $input->contractorId = $fixedExpense->getContractor()->getId();
        $input->contractorName = $fixedExpense->getContractor()->getName();
        $input->day = $fixedExpense->getDay();
        $input->amount = $fixedExpense->getAmountAsMoney()->toDecimalString();
        $input->description = $fixedExpense->getDescription();

        return $input;
    }
}
