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

class RemoveOldArtifactsCommand extends Command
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
            ->setName('php-censor:remove-old-artifacts')
            ->setDescription('Remove build artifacts older than the retention period.')
        ;
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->buildService->deleteOldArtifacts(BuildLimits::fromConfiguration($this->configuration)->artifactsRetentionDays, PUBLIC_DIR . 'artifacts');
        $output->writeln(sprintf('Removed %d artifact files.', $count));

        return 0;
    }
}
