<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\DeleteCommandController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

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

        $contentRow = $this
            ->getConnectionPool()
            ->getConnectionForTable('tt_content')
            ->select(['deleted'], 'tt_content', ['uid' => 296])
            ->fetchAssociative();

        self::assertEquals(1, $contentRow['deleted']);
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
        $row = $this
            ->getConnectionPool()
            ->getConnectionForTable('pages')
            ->select(['deleted'], 'pages', ['uid' => $uid])
            ->fetchAssociative();

        self::assertIsArray($row, 'Page ' . $uid . ' exists');

        return $row;
    }
}
