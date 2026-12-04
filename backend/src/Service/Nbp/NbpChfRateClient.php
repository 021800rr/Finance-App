<?php

declare(strict_types=1);

namespace App\Service\Nbp;

use App\Constant\Currencies;
use App\Entity\NbpChfRate;
use App\Exception\NbpUnavailableException;
use App\Util\DateParser;

/**
 * NBP's buying rate of CHF, table C: GET https://api.nbp.pl/api/exchangerates/rates/c/chf/{startDate}/{endDate}/
 * ?format=json answers {"table": "C", "code": "CHF", "rates": [{"no": "235/C/NBP/2026", "effectiveDate": "2026-12-03",
 * "bid": 4.7461, "ask": 4.8419}, ...]} for every working day of the range. Only "bid" is kept: the rate at which CHF
 * is bought, as the banks' rates entered by hand.
 */
final readonly class NbpChfRateClient
{
    public function __construct(private NbpApi $nbpApi)
    {
    }

    /**
     * The buying rates of every working day from $from to $to, both included, oldest first; none when NBP has none.
     *
     * @return list<NbpChfRate>
     *
     * @throws NbpUnavailableException
     */
    public function fetch(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $path = sprintf('/api/exchangerates/rates/c/chf/%s/%s/', $from->format('Y-m-d'), $to->format('Y-m-d'));
        $answer = $this->nbpApi->get($path);
        if (null === $answer) {
            return [];
        }
        if (!is_array($answer['rates'] ?? null) || 'CHF' !== ($answer['code'] ?? null)) {
            throw NbpUnavailableException::unexpectedContent($path, 'not the rates of CHF');
        }

        $rates = [];
        foreach ($answer['rates'] as $row) {
            $rates[] = $this->rate($row, $from, $to, $path);
        }
        usort($rates, static fn (NbpChfRate $a, NbpChfRate $b): int => $a->getRateDate() <=> $b->getRateDate());

        return $rates;
    }

    private function rate(mixed $row, \DateTimeImmutable $from, \DateTimeImmutable $to, string $path): NbpChfRate
    {
        $date = is_array($row) && is_string($row['effectiveDate'] ?? null)
            ? DateParser::tryParse($row['effectiveDate'])
            : null;
        if (null === $date || $date < $from || $date > $to) {
            throw NbpUnavailableException::unexpectedContent($path, 'a rate without a date of the range');
        }
        $bid = $row['bid'] ?? null;
        if ((!is_float($bid) && !is_int($bid)) || $bid <= 0) {
            throw NbpUnavailableException::unexpectedContent($path, 'a buying rate that is not a positive number');
        }

        // Rounded, not truncated: 4.5844 * 10000 is 45843.99999999999 in floating point.
        $minorUnits = (int) round($bid * 10 ** Currencies::EXCHANGE_RATE_SCALE);

        try {
            return new NbpChfRate($date, $minorUnits);
        } catch (\InvalidArgumentException $exception) {
            throw NbpUnavailableException::unexpectedContent($path, $exception->getMessage());
        }
    }
}
