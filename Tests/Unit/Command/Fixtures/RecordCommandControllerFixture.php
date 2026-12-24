<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\Command\Fixtures;

use FriendsOfTYPO3\Interest\Command\AbstractRecordCommandController;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Concrete record command that stores the processed input, so the input handling of
 * AbstractRecordCommandController can be tested without executing any record operations.
 */
class RecordCommandControllerFixture extends AbstractRecordCommandController
{
    public mixed $data = null;

    public mixed $metaData = null;

    protected function configure()
    {
        parent::configure();

        $this->addArgument('remoteId', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->data = $input->getOption('data');
        $this->metaData = $input->getOption('metaData');

        return 0;
    }
}
