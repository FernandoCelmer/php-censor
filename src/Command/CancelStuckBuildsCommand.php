<?php

declare(strict_types=1);

namespace PHPCensor\Command;

use Override;
use PHPCensor\Common\Application\ConfigurationInterface;
use PHPCensor\DatabaseManager;
use PHPCensor\Service\BuildService;
use PHPCensor\StoreRegistry;
use PHPCensor\Worker\BuildLimits;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

class CancelStuckBuildsCommand extends Command
{
    public function __construct(
        ConfigurationInterface $configuration,
        DatabaseManager $databaseManager,
        StoreRegistry $storeRegistry,
        LoggerInterface $logger,
        protected BuildService $buildService,
        ?string $name = null,
    ) {
        parent::__construct($configuration, $databaseManager, $storeRegistry, $logger, $name);
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->setName('php-censor:cancel-stuck-builds')
            ->setDescription('Fail the builds stuck in running with no worker alive.')
        ;
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->buildService->cancelStuckBuilds(BuildLimits::fromConfiguration($this->configuration)->stuckAfter, $this->logger);
        $output->writeln(sprintf('Cancelled %d stuck builds.', $count));

        return 0;
    }
}
