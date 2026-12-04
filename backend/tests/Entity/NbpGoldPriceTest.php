<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\NbpGoldPrice;
use PHPUnit\Framework\TestCase;

final class NbpGoldPriceTest extends TestCase
{
    public function testConstructorRejectsZeroPrice(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Price per gram must be between 1 and 99999999.');

        new NbpGoldPrice(new \DateTimeImmutable('2026-11-02'), 0);
    }

    public function testConstructorRejectsPriceAboveUpperBound(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Price per gram must be between 1 and 99999999.');

        new NbpGoldPrice(new \DateTimeImmutable('2026-11-02'), 100000000);
    }

    public function testConstructorRejectsADateOutsideTheBusinessRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new NbpGoldPrice(new \DateTimeImmutable('2024-12-31'), 47533);
    }

    public function testThePriceDateIsTheDayItself(): void
    {
        $price = new NbpGoldPrice(new \DateTimeImmutable('2026-11-02 13:45:00'), 47533);

        self::assertSame('2026-11-02 00:00:00', $price->getPriceDate()->format('Y-m-d H:i:s'));
    }

    public function testThePriceOfAGramIsInPln(): void
    {
        $money = (new NbpGoldPrice(new \DateTimeImmutable('2026-11-02'), 47533))->getPricePerGramAsMoney();

        self::assertSame('475.33', $money->toDecimalString());
        self::assertSame('PLN', $money->getCurrencyCode());
    }

    public function testAnOunceIsTheGramsOfATroyOunceTimesThePriceOfAGramRoundedToTheGrosz(): void
    {
        // 475.33 * 31.1034768 = 14784.415627344, 555.59 * 31.1034768 = 17280.780675312.
        $ounce = static fn (int $gram): string => (new NbpGoldPrice(new \DateTimeImmutable('2026-11-02'), $gram))
            ->getPricePerOunceAsMoney()
            ->toDecimalString();

        self::assertSame('14784.42', $ounce(47533));
        self::assertSame('17280.78', $ounce(55559));
        self::assertSame('0.31', $ounce(1));
    }
}
