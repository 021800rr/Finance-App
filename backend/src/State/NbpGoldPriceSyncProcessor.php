<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\NbpGoldPriceSyncResource;
use App\Exception\NbpUnavailableException;
use App\Service\Nbp\NbpCopySync;
use App\Service\Nbp\NbpGoldPriceCopy;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @implements ProcessorInterface<mixed, NbpGoldPriceSyncResource>
 */
final readonly class NbpGoldPriceSyncProcessor implements ProcessorInterface
{
    public function __construct(private NbpCopySync $sync, private NbpGoldPriceCopy $copy)
    {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = [],
    ): NbpGoldPriceSyncResource {
        try {
            // Today in the time zone of the application (Europe/Warsaw), as NBP dates its prices.
            $result = $this->sync->sync($this->copy, new \DateTimeImmutable('today'));
        } catch (NbpUnavailableException $exception) {
            // The server the API depends on failed, not the request. Symfony logs a 5xx with its cause.
            throw new HttpException(Response::HTTP_BAD_GATEWAY, $exception->getMessage(), $exception);
        }

        return NbpGoldPriceSyncResource::fromResult($result);
    }
}
