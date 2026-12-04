<?php

declare(strict_types=1);

namespace App\Service\Nbp;

use App\Exception\NbpUnavailableException;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The NBP API (https://api.nbp.pl) as JSON: an answer of 200 is its content, "404 Brak danych" (a range without a
 * single working day) is null, anything else is a failure of NBP.
 */
final readonly class NbpApi
{
    public function __construct(private HttpClientInterface $nbpClient)
    {
    }

    /**
     * @param string $path e.g. "/api/cenyzlota/2026-11-30/2026-12-02"; "?format=json" is added
     *
     * @return array<mixed>|null
     *
     * @throws NbpUnavailableException
     */
    public function get(string $path): ?array
    {
        try {
            $response = $this->nbpClient->request('GET', $path, ['query' => ['format' => 'json']]);
            $status = $response->getStatusCode();
            if (404 === $status) {
                return null;
            }
            if (200 !== $status) {
                throw NbpUnavailableException::status($path, $status);
            }

            return $response->toArray();
        } catch (DecodingExceptionInterface $exception) {
            throw NbpUnavailableException::unexpectedContent($path, $exception->getMessage());
        } catch (ExceptionInterface $exception) {
            throw NbpUnavailableException::noAnswer($path, $exception);
        }
    }
}
