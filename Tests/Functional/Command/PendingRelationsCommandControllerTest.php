<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\PendingRelationsCommandController;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use PHPUnit\Framework\Attributes\Test;

class PendingRelationsCommandControllerTest extends AbstractCommandControllerFunctionalTestCase
{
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
