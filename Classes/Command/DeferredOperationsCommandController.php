<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Command;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\DeferredRecordOperationRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Lists operations waiting for a record that hasn't been created. They might wait forever, e.g. if there is a mistake
 * in the remote ID.
 */
#[AsCommand(
    name: 'interest:deferred',
    description: 'List or delete operations waiting for a record that doesn\'t exist.'
)]
class DeferredOperationsCommandController extends Command
{
    public function __construct(private readonly DeferredRecordOperationRepository $repository)
    {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure()
    {
        $this
            ->addOption(
                'waiting-for',
                'w',
                InputOption::VALUE_REQUIRED,
                'Only include operations waiting for this remote ID.'
            )
            ->addOption(
                'older-than',
                'o',
                InputOption::VALUE_REQUIRED,
                'Only include operations deferred before this time, e.g. "30 days ago".'
            )
            ->addOption(
                'limit',
                'l',
                InputOption::VALUE_REQUIRED,
                'The maximum number of operations to list.',
                100
            )
            ->addOption(
                'delete',
                null,
                InputOption::VALUE_NONE,
                'Delete the operations instead of listing them. They will never be executed. Requires --older-than.'
            );
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dependentRemoteId = $input->getOption('waiting-for');

        $olderThan = $input->getOption('older-than') === null
            ? null
            : strtotime((string)$input->getOption('older-than'));

        // A period without "ago", such as "30 days", is in the future and would include all operations.
        if ($olderThan === false || $olderThan >= time()) {
            $output->writeln('<error>--older-than must be a time in the past, e.g. "30 days ago".</error>');

            return Command::INVALID;
        }

        if ($input->getOption('delete') === true) {
            if ($olderThan === null) {
                $output->writeln('<error>The option --delete requires --older-than.</error>');

                return Command::INVALID;
            }

            $output->writeln(
                'Deleted ' . $this->repository->deleteOlderThan($olderThan, $dependentRemoteId) . ' operations.'
            );

            return Command::SUCCESS;
        }

        $count = $this->repository->countAll($olderThan, $dependentRemoteId);

        if ($count === 0) {
            $output->writeln('<info>No deferred operations found.</info>');

            return Command::SUCCESS;
        }

        $rows = array_map(
            $this->formatRow(...),
            $this->repository->findAll(max(1, (int)$input->getOption('limit')), $olderThan, $dependentRemoteId)
        );

        (new Table($output))
            ->setHeaders(['Waiting for', 'Since', 'Operation', 'Table', 'Remote ID'])
            ->setRows($rows)
            ->render();

        $output->writeln('Showing ' . count($rows) . ' of ' . $count . ' operations.');

        return Command::SUCCESS;
    }

    /**
     * @param array $row
     * @return string[]
     */
    private function formatRow(array $row): array
    {
        $recordRepresentation = is_array($row['arguments']) ? $row['arguments'][0] ?? null : null;

        $identifier = $recordRepresentation instanceof RecordRepresentation
            ? $recordRepresentation->getRecordInstanceIdentifier()
            : null;

        return [
            $row['dependent_remote_id'],
            BackendUtility::calcAge($GLOBALS['EXEC_TIME'] - (int)$row['crdate']),
            $row['class'] === CreateRecordOperation::class ? 'create' : 'update',
            $identifier?->getTable() ?? '',
            $identifier?->getRemoteId() ?? '',
        ];
    }
}
