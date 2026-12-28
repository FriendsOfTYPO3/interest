<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Command;

use FriendsOfTYPO3\Interest\DataHandling\DataHandler;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AccessRestrictedException;
use FriendsOfTYPO3\Interest\DataHandling\PendingRelationResolver;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\WorkspaceUtility;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Attribute\AsNonSchedulableCommand;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsCommand(
    name: 'interest:pendingrelations',
    description: 'View statistics or process pending relations'
)]
#[AsNonSchedulableCommand]
class PendingRelationsCommandController extends Command
{
    /**
     * @inheritDoc
     */
    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        Bootstrap::initializeBackendAuthentication();
    }

    protected function configure()
    {
        parent::configure();

        $this
            ->addOption(
                'resolve',
                'r',
                InputOption::VALUE_NONE,
                'Attempt to resolve pending relations where both sides exist.'
            );
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $counts = [
            '_total' => [
                'count' => 0,
                'resolvable' => 0,
            ],
        ];

        $queryBuilder = $this->getQueryBuilder();

        $counts['_total']['count'] = (int)$queryBuilder
            ->count('*')->from(PendingRelationsRepository::TABLE_NAME)->executeQuery()
            ->fetchOne();

        if ($counts['_total']['count'] === 0) {
            $output->writeln('<info>No pending relations found.</info>');

            return 0;
        }

        $resolvableRelations = $this->getResolvableRelations();

        $counts['_total']['resolvable'] = count($resolvableRelations);

        $queryBuilder = $this->getQueryBuilder();

        $tables = $queryBuilder
            ->select('table')
            ->addSelectLiteral($queryBuilder->expr()->count('*', 'count'))
            ->from(PendingRelationsRepository::TABLE_NAME)
            ->groupBy('table')
            ->executeQuery()
            ->fetchAllKeyValue();

        $resolvableTables = array_count_values(array_column($resolvableRelations, 'table'));

        $rows = [];

        $rows[] = [
            'TOTAL',
            $counts['_total']['count'],
            $this->formatRedIfNonzero($counts['_total']['resolvable']),
        ];

        foreach ($tables as $table => $count) {
            $rows[] = [
                $table,
                (int)$count,
                $this->formatRedIfNonzero($resolvableTables[$table] ?? 0),
            ];
        }

        $table = new Table($output);

        $table->setHeaders(['Table', 'Pending', 'Resolvable']);
        $table->setRows($rows);

        $table->render();

        if ($input->getOption('resolve') === false) {
            return 0;
        }

        $progressBar = new ProgressBar($output);
        $progressBar->setMaxSteps($counts['_total']['resolvable']);

        /** @var PendingRelationResolver $pendingRelationResolver */
        $pendingRelationResolver = GeneralUtility::makeInstance(PendingRelationResolver::class);

        foreach ($resolvableRelations as $resolvableRelation) {
            $output->writeln(
                var_export(['resolvableRelation' => $resolvableRelation], true),
                OutputInterface::VERBOSITY_VERY_VERBOSE
            );

            // Uses a new DataHandler each time. This can probably by optimized by running e.g. 50 changes at a time,
            // but with thousands of changes we shouldn't run them all in one operation due to memory concerns.
            try {
                $errors = $pendingRelationResolver->resolve(
                    $resolvableRelation,
                    $resolvableRelation['_foreign_table'],
                    (int)$resolvableRelation['_foreign_uid']
                );
            } catch (AccessRestrictedException $exception) {
                $errors = [$exception->getMessage()];
            }

            if ($errors !== []) {
                foreach ($errors as $error) {
                    $output->writeln('<error>' . $error . '</error>');
                }

                return 1;
            }

            $progressBar->advance();
        }

        // @extensionScannerIgnoreLine
        $progressBar->finish();

        return 0;
    }

    /**
     * Returns the pending relations to records that exist in the workspace of the relation.
     *
     * @return array
     */
    protected function getResolvableRelations(): array
    {
        $queryBuilder = $this->getQueryBuilder();

        $relations = $queryBuilder
            ->select('p.*', 'm.table as _foreign_table', 'm.uid_local as _foreign_uid')
            ->from(PendingRelationsRepository::TABLE_NAME, 'p')
            ->join(
                'p',
                RemoteIdMappingRepository::TABLE_NAME,
                'm',
                $queryBuilder->expr()->eq(
                    'p.remote_id',
                    $queryBuilder->quoteIdentifier('m.remote_id')
                )
            )
            ->executeQuery()
            ->fetchAllAssociative();

        return array_values(
            array_filter(
                $relations,
                static fn(array $relation): bool => WorkspaceUtility::isVisible(
                    $relation['_foreign_table'],
                    (int)$relation['_foreign_uid'],
                    (int)$relation['workspace']
                )
            )
        );
    }

    /**
     * Returns a QueryBuilder for self::TABLE_NAME.
     *
     * @return QueryBuilder
     */
    protected function getQueryBuilder(): QueryBuilder
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable(PendingRelationsRepository::TABLE_NAME);
    }

    protected function formatRedIfNonzero(int $number): string
    {
        if ($number === 0) {
            return (string)$number;
        }

        return '<fg=red>' . $number . '</>';
    }
}
