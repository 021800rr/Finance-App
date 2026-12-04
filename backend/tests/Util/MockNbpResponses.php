<?php

declare(strict_types=1);

namespace App\Tests\Util;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Every HTTP request of the test environment ends here instead of on the network (framework.http_client
 * .mock_response_factory in config/packages/framework.yaml), so no test ever reaches NBP. A test queues the answers
 * before the request that needs them, and reads which URLs were requested. A request without a queued answer fails.
 */
final class MockNbpResponses
{
    /** @var list<string> */
    public array $requestedUrls = [];

    /** @var list<MockResponse> */
    private array $answers = [];

    public function queue(MockResponse ...$answers): void
    {
        array_push($this->answers, ...$answers);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $this->requestedUrls[] = $url;
        $answer = array_shift($this->answers);
        if (null === $answer) {
            throw new \LogicException(sprintf('No answer queued for %s %s: the tests never reach NBP.', $method, $url));
        }

        return $answer;
    }
}
