<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\NbpChfRateSyncResource;
use App\Exception\NbpUnavailableException;
use App\Service\Nbp\NbpChfRateCopy;
use App\Service\Nbp\NbpCopySync;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @implements ProcessorInterface<mixed, NbpChfRateSyncResource>
 */
final readonly class NbpChfRateSyncProcessor implements ProcessorInterface
{
    public function __construct(private NbpCopySync $sync, private NbpChfRateCopy $copy)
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
    ): NbpChfRateSyncResource {
        try {
            // Today in the time zone of the application (Europe/Warsaw), as NBP dates its tables.
            $result = $this->sync->sync($this->copy, new \DateTimeImmutable('today'));
        } catch (NbpUnavailableException $exception) {
            // The server the API depends on failed, not the request. Symfony logs a 5xx with its cause.
            throw new HttpException(Response::HTTP_BAD_GATEWAY, $exception->getMessage(), $exception);
        }

        return NbpChfRateSyncResource::fromResult($result);
    }
}
