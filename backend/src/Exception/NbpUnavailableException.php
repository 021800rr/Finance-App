<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * NBP did not give the gold prices: no connection, an answer other than 200 and 404, or one that is not the list of
 * prices NBP documents. The API answers it with 502 Bad Gateway.
 */
final class NbpUnavailableException extends \RuntimeException
{
    public static function noAnswer(string $url, \Throwable $previous): self
    {
        return new self(sprintf('NBP did not answer %s: %s', $url, $previous->getMessage()), previous: $previous);
    }

    public static function status(string $url, int $status): self
    {
        return new self(sprintf('NBP answered %s with HTTP %d.', $url, $status));
    }

    public static function unexpectedContent(string $url, string $why): self
    {
        return new self(sprintf('NBP answered %s with unexpected content: %s.', $url, $why));
    }
}
