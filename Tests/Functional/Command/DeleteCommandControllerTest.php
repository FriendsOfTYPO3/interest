<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\DeleteCommandController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;

class DeleteCommandControllerTest extends AbstractCommandControllerFunctionalTestCase
{
    public static function interactiveDataProvider(): array
    {
        return [
            'interactive' => [true],
            'non-interactive' => [false],
        ];
    }

    #[Test]
    #[DataProvider('interactiveDataProvider')]
    public function deletesRecord(bool $interactive): void
    {
        $commandTester = $this->getCommandTester(new DeleteCommandController('interest:delete'));

        $exitCode = $commandTester->execute(
            ['remoteId' => 'Dummy1234Page'],
            ['interactive' => $interactive]
        );

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertEquals(1, $this->getPageRow(4)['deleted']);
    }

    #[Test]
    public function deletesMultipleRecordsFromDifferentTables(): void
    {
        $commandTester = $this->getCommandTester(new DeleteCommandController('interest:delete'));

        $exitCode = $commandTester->execute(['remoteId' => 'Dummy1234Page, ContentElement2']);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertEquals(1, $this->getPageRow(4)['deleted']);
        self::assertEquals(1, $this->getRow('tt_content', 296)['deleted']);
    }

    #[Test]
    public function nonExistingRemoteIdReturnsErrorCodeAndDeletesOtherRecords(): void
    {
        $commandTester = $this->getCommandTester(new DeleteCommandController('interest:delete'));

        $exitCode = $commandTester->execute(['remoteId' => 'CommandNonExistingPage,Dummy1234Page']);

        self::assertSame(255, $exitCode);

        self::assertEquals(1, $this->getPageRow(4)['deleted']);
    }

    protected function getPageRow(int $uid): array
    {
        return $this->getRow('pages', $uid);
    }

    /**
     * Returns the row including the "deleted" field. Restrictions are removed, as the default restrictions would
     * hide the deleted records these tests are looking for.
     *
     * @param string $table
     * @param int $uid
     * @return array
     */
    protected function getRow(string $table, int $uid): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        $row = $queryBuilder
            ->select('deleted')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();

        self::assertIsArray($row, 'Record ' . $table . ':' . $uid . ' exists');

        return $row;
    }
}
