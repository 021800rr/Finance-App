<?php

declare(strict_types=1);

namespace App\Constant;

final class Gold
{
    /**
     * Grams of fine gold in one troy ounce, exactly. A 1 oz bullion coin (a Krugerrand, 916.7 fine) weighs more,
     * 33.93 g, but holds exactly this much fine gold, and NBP prices a gram of fine gold (1000).
     */
    public const string TROY_OUNCE_GRAMS = '31.1034768';

    public const int TROY_OUNCE_GRAMS_SCALE = 7;

    /**
     * @codeCoverageIgnore The class has only constants: no instance is ever made, so this never runs.
     */
    private function __construct()
    {
    }
}
