<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\NbpChfRate;
use PHPUnit\Framework\TestCase;

final class NbpChfRateTest extends TestCase
{
    public function testConstructorRejectsZeroRate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Bid must be between 1 and 999999.');

        new NbpChfRate(new \DateTimeImmutable('2026-12-03'), 0);
    }

    public function testConstructorRejectsRateAboveUpperBound(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Bid must be between 1 and 999999.');

        new NbpChfRate(new \DateTimeImmutable('2026-12-03'), 1000000);
    }

    public function testConstructorRejectsADateOutsideTheBusinessRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new NbpChfRate(new \DateTimeImmutable('2071-01-01'), 47461);
    }

    public function testTheRateIsPlnForOneChfWithFourDecimalPlacesOnItsDay(): void
    {
        $rate = new NbpChfRate(new \DateTimeImmutable('2026-12-03 13:45:00'), 47461);

        self::assertSame('2026-12-03 00:00:00', $rate->getRateDate()->format('Y-m-d H:i:s'));
        self::assertSame('4.7461', $rate->getBidAsMoney()->toDecimalString());
        self::assertSame('PLN', $rate->getBidAsMoney()->getCurrencyCode());
    }
}
