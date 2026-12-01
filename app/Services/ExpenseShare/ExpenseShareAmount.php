<?php

declare(strict_types=1);

namespace FireflyIII\Services\ExpenseShare;

use InvalidArgumentException;

use function Safe\preg_match;

/**
 * Split a positive decimal amount into two parts using the currency minor unit.
 * The remainder of one minor unit, when the total is odd, is assigned to the initiator.
 */
final class ExpenseShareAmount
{
    /**
     * @return array{initiator: string, counterparty: string}
     */
    public static function split(string $amount, int $decimalPlaces): array
    {
        if ($decimalPlaces < 0 || $decimalPlaces > 12) {
            throw new InvalidArgumentException('Currency decimal places are out of range.');
        }
        if (1 !== preg_match('/^\d+(\.\d+)?$/', $amount)) {
            throw new InvalidArgumentException('Amount must be a positive decimal number.');
        }

        $fraction          = explode('.', $amount)[1] ?? '';
        if (strlen($fraction) > $decimalPlaces) {
            throw new InvalidArgumentException('Amount has more decimal places than the currency allows.');
        }

        $normalized        = bcadd($amount, '0', $decimalPlaces);
        if (1 !== bccomp($normalized, '0', $decimalPlaces)) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        $factor            = bcpow('10', (string) $decimalPlaces, 0);
        $minorUnits        = bcmul($normalized, $factor, 0);
        $counterpartyMinor = bcdiv($minorUnits, '2', 0);
        $initiatorMinor    = bcsub($minorUnits, $counterpartyMinor, 0);
        if (1 !== bccomp($initiatorMinor, '0', 0) || 1 !== bccomp($counterpartyMinor, '0', 0)) {
            throw new InvalidArgumentException('Amount is too small to split into two positive shares.');
        }

        return [
            'initiator'    => bcdiv($initiatorMinor, $factor, $decimalPlaces),
            'counterparty' => bcdiv($counterpartyMinor, $factor, $decimalPlaces),
        ];
    }
}
