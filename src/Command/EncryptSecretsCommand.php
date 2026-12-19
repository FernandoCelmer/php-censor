<?php

declare(strict_types=1);

namespace PHPCensor\Command;

use Override;
use PHPCensor\Common\Application\ConfigurationInterface;
use PHPCensor\DatabaseManager;
use PHPCensor\Model\Secret;
use PHPCensor\Security\SecretCipher;
use PHPCensor\Store\SecretStore;
use PHPCensor\StoreRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

class EncryptSecretsCommand extends Command
{
    public function __construct(
        ConfigurationInterface $configuration,
        DatabaseManager $databaseManager,
        StoreRegistry $storeRegistry,
        LoggerInterface $logger,
        private readonly SecretStore $secretStore,
        ?string $name = null,
    ) {
        parent::__construct($configuration, $databaseManager, $storeRegistry, $logger, $name);
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->setName('php-censor:encrypt-secrets')
            ->addOption('generate-key', null, InputOption::VALUE_NONE, 'Print a new random SECRETS_KEY and exit')
            ->setDescription('Encrypt the secrets still stored in clear with SECRETS_KEY.')
        ;
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ((bool) $input->getOption('generate-key')) {
            $output->writeln(SecretCipher::generateKey());

            return 0;
        }

        if (!SecretCipher::fromEnvironment()->hasKey()) {
            $output->writeln('<error>SECRETS_KEY is not set. Generate one with --generate-key.</error>');

            return 1;
        }

        $encrypted = 0;
        $secrets = $this->secretStore->getAll();

        /** @var Secret $secret */
        foreach ($secrets['items'] as $secret) {
            if ($secret->isStoredEncrypted()) {
                continue;
            }

            $secret->setValue((string) $secret->getValue());
            $this->secretStore->save($secret);
            ++$encrypted;
        }

        $output->writeln(sprintf('Encrypted %d secrets.', $encrypted));

        return 0;
    }
}
