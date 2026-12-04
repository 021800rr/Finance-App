<?php

declare(strict_types=1);

namespace App\Service\Nbp;

use App\Constant\Currencies;
use App\Entity\NbpGoldPrice;
use App\Exception\NbpUnavailableException;
use App\Util\DateParser;

/**
 * NBP's gold prices: GET https://api.nbp.pl/api/cenyzlota/{startDate}/{endDate}?format=json answers
 * [{"data": "2026-11-02", "cena": 512.34}, ...], the price of one gram of fine gold in PLN for every working day of the
 * range.
 */
final readonly class NbpGoldPriceClient
{
    public function __construct(private NbpApi $nbpApi)
    {
    }

    /**
     * The prices of every working day from $from to $to, both included, oldest first; none when NBP has none.
     *
     * @return list<NbpGoldPrice>
     *
     * @throws NbpUnavailableException
     */
    public function fetch(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $path = sprintf('/api/cenyzlota/%s/%s', $from->format('Y-m-d'), $to->format('Y-m-d'));
        $prices = [];
        foreach ($this->nbpApi->get($path) ?? [] as $row) {
            $prices[] = $this->price($row, $from, $to, $path);
        }
        usort($prices, static fn (NbpGoldPrice $a, NbpGoldPrice $b): int => $a->getPriceDate() <=> $b->getPriceDate());

        return $prices;
    }

    private function price(mixed $row, \DateTimeImmutable $from, \DateTimeImmutable $to, string $path): NbpGoldPrice
    {
        $date = is_array($row) && is_string($row['data'] ?? null) ? DateParser::tryParse($row['data']) : null;
        if (null === $date || $date < $from || $date > $to) {
            throw NbpUnavailableException::unexpectedContent($path, 'a price without a date of the range');
        }
        $price = $row['cena'] ?? null;
        if ((!is_float($price) && !is_int($price)) || $price <= 0) {
            throw NbpUnavailableException::unexpectedContent($path, 'a price that is not a positive number');
        }

        // Rounded, not truncated: 475.33 * 100 is 47532.999..., which (int) would make 47532 grosze.
        $minorUnits = (int) round($price * 10 ** Currencies::MINOR_UNIT_SCALE);

        try {
            return new NbpGoldPrice($date, $minorUnits);
        } catch (\InvalidArgumentException $exception) {
            throw NbpUnavailableException::unexpectedContent($path, $exception->getMessage());
        }
    }
}
