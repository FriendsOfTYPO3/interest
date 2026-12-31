<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Command;

use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\StopRecordOperationException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\NotFoundException;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Workspace\WorkspaceResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Core\Bootstrap;

/**
 * Deletes records that the data source no longer mentions.
 */
#[AsCommand(
    name: 'interest:prune',
    description: 'Delete records that have not been mentioned in a request for some time.'
)]
class PruneCommandController extends Command
{
    public function __construct(private readonly RemoteIdMappingRepository $mappingRepository)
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
                'untouched-since',
                's',
                InputOption::VALUE_REQUIRED,
                'Required. Delete records not mentioned since this time, e.g. "2 days ago".'
            )
            ->addOption(
                'table',
                't',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Only delete records in this table. Can be used multiple times.'
            )
            ->addOption(
                'max',
                'm',
                InputOption::VALUE_REQUIRED,
                'Don\'t delete anything if there are more records than this, e.g. because an import has failed.'
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'List the records without deleting them.'
            );
    }

    /**
     * @inheritDoc
     */
    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        Bootstrap::initializeBackendAuthentication();
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $timestamp = strtotime((string)$input->getOption('untouched-since'));

        // A period without "ago", such as "2 days", is in the future and would include all records.
        if ($timestamp === false || $timestamp >= time()) {
            $output->writeln('<error>--untouched-since must be a time in the past, e.g. "2 days ago".</error>');

            return Command::INVALID;
        }

        $max = $input->getOption('max');

        if ($max !== null && !ctype_digit((string)$max)) {
            $output->writeln('<error>--max: "' . $max . '" is not a number.</error>');

            return Command::INVALID;
        }

        $tables = $this->mappingRepository->findTablesUntouchedSince($timestamp, $input->getOption('table'));

        if ($input->getOption('dry-run') === true) {
            foreach ($tables as $remoteId => $table) {
                $output->writeln($table . ': ' . $remoteId);
            }

            $output->writeln(count($tables) . ' records would be deleted.');

            return Command::SUCCESS;
        }

        if ($max !== null && count($tables) > (int)$max) {
            $output->writeln(
                '<error>' . count($tables) . ' records would be deleted, but the maximum is ' . $max
                . '. No records have been deleted.</error>'
            );

            return Command::FAILURE;
        }

        return $this->deleteRecords($tables, $output);
    }

    /**
     * @param array<int|string, string> $tables Tables, with remote IDs as keys.
     * @param OutputInterface $output
     * @return int Exit code
     */
    private function deleteRecords(array $tables, OutputInterface $output): int
    {
        $deletedCount = 0;

        // A page can only be deleted when it's empty, so delete pages last and try again if a subpage has been deleted.
        $pages = array_filter($tables, static fn(string $table): bool => $table === 'pages');

        $errors = $this->tryToDeleteRecords(array_diff_key($tables, $pages), $deletedCount, $output);

        do {
            $previousDeletedCount = $deletedCount;

            $pageErrors = $this->tryToDeleteRecords($pages, $deletedCount, $output);

            $pages = array_intersect_key($pages, $pageErrors);
        } while ($pages !== [] && $deletedCount > $previousDeletedCount);

        foreach ($errors + $pageErrors as $remoteId => $error) {
            $output->writeln('<error>' . $remoteId . ': ' . $error . '</error>');
        }

        $output->writeln('Deleted ' . $deletedCount . ' records.');

        return $errors + $pageErrors === [] ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param array<int|string, string> $tables Tables, with remote IDs as keys.
     * @param int $deletedCount Increased by the number of deleted records.
     * @param OutputInterface $output
     * @return array<int|string, string> Error messages, with remote IDs as keys.
     */
    private function tryToDeleteRecords(array $tables, int &$deletedCount, OutputInterface $output): array
    {
        $errors = [];

        foreach ($tables as $remoteId => $table) {
            try {
                (new DeleteRecordOperation(
                    new RecordRepresentation(
                        [],
                        new RecordInstanceIdentifier($table, (string)$remoteId, '', WorkspaceResolver::LIVE_WORKSPACE)
                    )
                ))();

                $deletedCount++;

                $output->writeln('Deleted ' . $table . ': ' . $remoteId, OutputInterface::VERBOSITY_VERBOSE);
            } catch (NotFoundException | StopRecordOperationException) {
                // Already deleted together with another record, only exists as a draft, or stopped by an event handler.
                continue;
            } catch (\Throwable $throwable) {
                $errors[$remoteId] = $throwable->getMessage();
            }
        }

        return $errors;
    }
}
