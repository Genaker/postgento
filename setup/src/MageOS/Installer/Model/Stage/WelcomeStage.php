<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 */
declare(strict_types=1);

namespace MageOS\Installer\Model\Stage;

use MageOS\Installer\Model\InstallationContext;
use Morozov\PgCompat\Console\ElephantLogo;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Welcome stage - displays welcome message
 */
class WelcomeStage extends AbstractStage
{
    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'Welcome';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Display welcome message and installation overview';
    }

    /**
     * @inheritDoc
     */
    public function canGoBack(): bool
    {
        // Can't go back from welcome screen
        return false;
    }

    /**
     * @inheritDoc
     */
    public function getProgressWeight(): int
    {
        // Welcome screen is basically 0% progress
        return 0;
    }

    /**
     * @inheritDoc
     */
    public function execute(InstallationContext $context, OutputInterface $output): StageResult
    {
        (new ElephantLogo($output))->show(
            ['Magento on PostgreSQL', '<fg=gray>A fork of Mage-OS</>'],
            'Magento on PostgreSQL'
        );
        $output->writeln('');
        $output->writeln('This wizard will guide you through the installation process:');
        $output->writeln('');
        $output->writeln('  • PostgreSQL database');
        $output->writeln('  • Admin account setup');
        $output->writeln('  • Store configuration');
        $output->writeln('  • Optional services (Redis, RabbitMQ, etc.)');
        $output->writeln('  • Theme installation');
        $output->writeln('');
        $output->writeln('<fg=yellow>💡 You can review and change your configuration in the summary step.</>');
        $output->writeln('<fg=yellow>💡 Your configuration will be saved if installation fails so you can resume.</>');
        $output->writeln('');

        // Simple confirmation to start
        $start = \Laravel\Prompts\confirm(
            label: 'Ready to begin?',
            default: true
        );

        if (!$start) {
            return StageResult::abort('Installation cancelled by user');
        }

        return StageResult::continue();
    }
}
