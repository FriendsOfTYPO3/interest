<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\PendingRelationsCommandController;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use PHPUnit\Framework\Attributes\Test;

class PendingRelationsCommandControllerTest extends AbstractCommandControllerFunctionalTestCase
{
    /**
     * The interest_test fixture extension adds tt_content.tx_interesttest_relations, which allows relations to pages
     * and tt_content.
     */
    protected array $testExtensionsToLoad = [
        'friendsoftypo3/interest',
        __DIR__ . '/../Fixtures/Extensions/interest_test',
    ];

    #[Test]
    public function reportsWhenThereAreNoPendingRelations(): void
    {
        $commandTester = $this->getCommandTester(new PendingRelationsCommandController('interest:pendingrelations'));

        $exitCode = $commandTester->execute([]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('No pending relations found.', $commandTester->getDisplay());
    }

    #[Test]
    public function showsStatisticsPerTable(): void
    {
        $this->addPendingRelations();

        $commandTester = $this->getCommandTester(new PendingRelationsCommandController('interest:pendingrelations'));

        $exitCode = $commandTester->execute([]);

        self::assertSame(0, $exitCode);

        $display = $commandTester->getDisplay();

        self::assertMatchesRegularExpression('/\|\s*TOTAL\s*\|\s*3\s*\|\s*1\s*\|/', $display, 'Total row');
        self::assertMatchesRegularExpression('/\|\s*tt_content\s*\|\s*2\s*\|\s*1\s*\|/', $display, 'tt_content row');
        self::assertMatchesRegularExpression('/\|\s*pages\s*\|\s*1\s*\|\s*0\s*\|/', $display, 'pages row');

        self::assertSame(3, $this->countPendingRelations(), 'Pending relations are not resolved without --resolve');
    }

    #[Test]
    public function resolvesPendingRelationsWhereBothSidesExist(): void
    {
        $this->addPendingRelations();

        $commandTester = $this->getCommandTester(new PendingRelationsCommandController('interest:pendingrelations'));

        $exitCode = $commandTester->execute(['--resolve' => true]);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        $contentRow = $this
            ->getConnectionPool()
            ->getConnectionForTable('tt_content')
            ->select(['records'], 'tt_content', ['uid' => 296])
            ->fetchAssociative();

        self::assertSame('297', (string)$contentRow['records'], 'The relation to "ContentElement" is added');

        self::assertSame(2, $this->countPendingRelations(), 'Only the resolvable relation is removed');
    }

    #[Test]
    public function resolvedRelationsAreAddedToExistingRelations(): void
    {
        // tt_content.pages relates to another table (pages).
        $this
            ->getConnectionPool()
            ->getConnectionForTable('tt_content')
            ->update('tt_content', ['pages' => '4'], ['uid' => 296]);

        // tt_content.tx_interesttest_relations relates to multiple tables, so relations are stored with table prefix.
        $this
            ->getConnectionPool()
            ->getConnectionForTable('tt_content')
            ->update('tt_content', ['tx_interesttest_relations' => 'pages_4'], ['uid' => 297]);

        $connection = $this
            ->getConnectionPool()
            ->getConnectionForTable(PendingRelationsRepository::TABLE_NAME);

        // "Dummy12Page" is mapped to pages:2.
        $connection->insert(
            PendingRelationsRepository::TABLE_NAME,
            ['table' => 'tt_content', 'field' => 'pages', 'record_uid' => 296, 'remote_id' => 'Dummy12Page']
        );

        // tt_content.records relates to the same table. Record 300 already relates to 297 and 298. "ContentElement2" is
        // mapped to tt_content:296.
        $connection->insert(
            PendingRelationsRepository::TABLE_NAME,
            ['table' => 'tt_content', 'field' => 'records', 'record_uid' => 300, 'remote_id' => 'ContentElement2']
        );

        $connection->insert(
            PendingRelationsRepository::TABLE_NAME,
            [
                'table' => 'tt_content',
                'field' => 'tx_interesttest_relations',
                'record_uid' => 297,
                'remote_id' => 'ContentElement2',
            ]
        );

        $commandTester = $this->getCommandTester(new PendingRelationsCommandController('interest:pendingrelations'));

        $exitCode = $commandTester->execute(['--resolve' => true]);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        $contentConnection = $this->getConnectionPool()->getConnectionForTable('tt_content');

        self::assertSame(
            '4,2',
            (string)$contentConnection->select(['pages'], 'tt_content', ['uid' => 296])->fetchOne(),
            'The relation to another table is added to the existing relation'
        );

        self::assertSame(
            '297,298,296',
            (string)$contentConnection->select(['records'], 'tt_content', ['uid' => 300])->fetchOne(),
            'The relation to the same table is added to the existing relations'
        );

        self::assertSame(
            'pages_4,tt_content_296',
            (string)$contentConnection->select(['tx_interesttest_relations'], 'tt_content', ['uid' => 297])->fetchOne(),
            'The relation is added with table prefix in a field relating to multiple tables'
        );

        self::assertSame(0, $this->countPendingRelations());
    }

    /**
     * Adds one resolvable and two unresolvable pending relations. "ContentElement" is mapped to tt_content:297.
     */
    protected function addPendingRelations(): void
    {
        $connection = $this
            ->getConnectionPool()
            ->getConnectionForTable(PendingRelationsRepository::TABLE_NAME);

        foreach (
            [
                ['tt_content', 'records', 296, 'ContentElement'],
                ['tt_content', 'records', 296, 'CommandNonExistingContentElement'],
                ['pages', 'shortcut', 2, 'CommandNonExistingPage'],
            ] as [$table, $field, $recordUid, $remoteId]
        ) {
            $connection->insert(
                PendingRelationsRepository::TABLE_NAME,
                [
                    'table' => $table,
                    'field' => $field,
                    'record_uid' => $recordUid,
                    'remote_id' => $remoteId,
                ]
            );
        }
    }

    protected function countPendingRelations(): int
    {
        return $this
            ->getConnectionPool()
            ->getConnectionForTable(PendingRelationsRepository::TABLE_NAME)
            ->count('*', PendingRelationsRepository::TABLE_NAME, []);
    }
}
