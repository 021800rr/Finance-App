<?php

declare(strict_types=1);

namespace App\Command;

use App\Exception\NbpUnavailableException;
use App\Service\Demo\DemoMarketData;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:demo-data',
    description: 'Replaces the CHF rates of the banks and the gold prices with demonstration data that follows NBP '
    .'(dev only).',
)]
final class DemoDataCommand extends Command
{
    public function __construct(
        private readonly DemoMarketData $demoMarketData,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // It deletes what was typed in by hand: never on real data.
        if ('dev' !== $this->environment) {
            $io->error(sprintf('Demo data is loaded in the dev environment only, not in "%s".', $this->environment));

            return Command::FAILURE;
        }

        try {
            $stored = $this->demoMarketData->load(new \DateTimeImmutable('today'));
        } catch (NbpUnavailableException $exception) {
            // Not a failure of the installation (make symfony goes on): the data of the fixtures stay.
            $io->warning(sprintf('NBP did not answer, the data stay as they were: %s', $exception->getMessage()));

            return Command::SUCCESS;
        }

        $io->success(sprintf('Stored %d CHF rates and %d gold prices.', $stored['rates'], $stored['prices']));

        return Command::SUCCESS;
    }
}
