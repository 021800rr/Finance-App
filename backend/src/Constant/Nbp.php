<?php

declare(strict_types=1);

namespace App\Constant;

/**
 * The settings of the local copies of NBP data, in one place. A first day counts only while its copy is empty: once the
 * copy has days, each fill goes on from the day after the newest one.
 */
final class Nbp
{
    /** The first day of the copy of the gold prices. A Sunday: the first price stored is of Monday, 2026-03-23. */
    public const string GOLD_PRICES_FIRST_DAY = '2026-03-22';

    /** The first day of the copy of the buying rate of CHF. A Saturday: the first rate stored is of 2026-01-26. */
    public const string CHF_RATES_FIRST_DAY = '2026-01-24';

    /**
     * The longest range NBP answers: its end at most 367 days after its start; one day more is
     * "400 Przekroczony limit 367 dni" (checked against NBP on 2026-12-04, for the gold prices and for table C).
     */
    public const int MAX_RANGE_DAYS = 367;

    /**
     * @codeCoverageIgnore The class has only constants: no instance is ever made, so this never runs.
     */
    private function __construct()
    {
    }
}
