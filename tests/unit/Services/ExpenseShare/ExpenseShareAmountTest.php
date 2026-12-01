<?php

declare(strict_types=1);

namespace Tests\unit\Services\ExpenseShare;

use FireflyIII\Services\ExpenseShare\ExpenseShareAmount;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @covers \FireflyIII\Services\ExpenseShare\ExpenseShareAmount
 */
final class ExpenseShareAmountTest extends TestCase
{
    public function testOddMinorUnitGoesToInitiator(): void
    {
        $parts = ExpenseShareAmount::split('100.01', 2);

        $this->assertSame('50.01', $parts['initiator']);
        $this->assertSame('50.00', $parts['counterparty']);
        $this->assertSame(0, bccomp('100.01', bcadd($parts['initiator'], $parts['counterparty'], 2), 2));
    }

    public function testEvenSplitHasNoRemainder(): void
    {
        $parts = ExpenseShareAmount::split('100.00', 2);

        $this->assertSame('50.00', $parts['initiator']);
        $this->assertSame('50.00', $parts['counterparty']);
    }

    public function testZeroDecimalCurrency(): void
    {
        $parts = ExpenseShareAmount::split('5', 0);

        $this->assertSame('3', $parts['initiator']);
        $this->assertSame('2', $parts['counterparty']);
    }

    public function testTooManyDecimalsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ExpenseShareAmount::split('100.001', 2);
    }

    public function testZeroIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ExpenseShareAmount::split('0.00', 2);
    }

    public function testSingleMinorUnitCannotMakeTwoPositiveShares(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ExpenseShareAmount::split('0.01', 2);
    }
}
