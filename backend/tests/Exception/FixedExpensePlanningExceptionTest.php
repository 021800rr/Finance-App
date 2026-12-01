<?php

declare(strict_types=1);

namespace App\Tests\Exception;

use App\Exception\FixedExpensePlanningException;
use PHPUnit\Framework\TestCase;

final class FixedExpensePlanningExceptionTest extends TestCase
{
    public function testErrorCodeAndParamsAreListedExplicitly(): void
    {
        $exception = FixedExpensePlanningException::currencyMismatch('PLN', 'ACC-1', 'CHF');

        self::assertSame('fixed_expense.plan_currency_mismatch', $exception->getErrorCode());
        self::assertSame(
            ['expenseCurrency' => 'PLN', 'account' => 'ACC-1', 'accountCurrency' => 'CHF'],
            $exception->getErrorParams(),
        );
    }
}
