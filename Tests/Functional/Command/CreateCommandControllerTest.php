<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\CreateCommandController;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\IdentityConflictException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class CreateCommandControllerTest extends AbstractCommandControllerFunctionalTestCase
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
    public function createsRecord(bool $interactive): void
    {
        $remoteId = 'CommandCreatedPage' . ($interactive ? 'Interactive' : 'NonInteractive');

        $commandTester = $this->getCommandTester(new CreateCommandController('interest:create'));

        $exitCode = $commandTester->execute(
            [
                'endpoint' => 'pages',
                'remoteId' => $remoteId,
                '--data' => '{"title":"Created by command","pid":"Dummy1234Page"}',
            ],
            ['interactive' => $interactive]
        );

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        $record = $this->getRecordByRemoteId('pages', $remoteId);

        self::assertSame('Created by command', $record['title']);
        self::assertEquals(4, $record['pid']);
    }

    #[Test]
    public function createsRecordWithDataFromInputStream(): void
    {
        $commandTester = $this->getCommandTester(new CreateCommandController('interest:create'));

        $commandTester->setInputs(['{"title":"Created from stream","pid":"Dummy1234Page"}']);

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'CommandStreamPage',
        ]);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertSame(
            'Created from stream',
            $this->getRecordByRemoteId('pages', 'CommandStreamPage')['title']
        );
    }

    #[Test]
    public function createsRecordsInBatch(): void
    {
        $commandTester = $this->getCommandTester(new CreateCommandController('interest:create'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'ignored',
            '--batch' => true,
            '--data' => json_encode([
                'CommandBatchPage1' => ['title' => 'Batch page 1', 'pid' => 'Dummy1234Page'],
                'CommandBatchPage2' => ['title' => 'Batch page 2', 'pid' => 'Dummy1234Page'],
            ]),
        ]);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertSame('Batch page 1', $this->getRecordByRemoteId('pages', 'CommandBatchPage1')['title']);
        self::assertSame('Batch page 2', $this->getRecordByRemoteId('pages', 'CommandBatchPage2')['title']);
        self::assertSame(0, $this->mappingRepository->get('ignored'), 'The remoteId argument is ignored in batch mode');
    }

    #[Test]
    public function existingRemoteIdThrowsException(): void
    {
        $commandTester = $this->getCommandTester(new CreateCommandController('interest:create'));

        $this->expectException(IdentityConflictException::class);

        $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'Dummy1234Page',
            '--data' => '{"title":"Changed title"}',
        ]);
    }

    #[Test]
    public function existingRecordIsUpdatedWithUpdateOption(): void
    {
        $commandTester = $this->getCommandTester(new CreateCommandController('interest:create'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'Dummy1234Page',
            '--update' => true,
            '--data' => '{"title":"Changed title"}',
        ]);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertSame('Changed title', $this->getRecordByRemoteId('pages', 'Dummy1234Page')['title']);
    }

    #[Test]
    public function failedOperationReturnsErrorCode(): void
    {
        $commandTester = $this->getCommandTester(new CreateCommandController('interest:create'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'CommandInvalidPage',
            '--data' => '{"title":"Invalid","pid":"Dummy1234Page","nonExistingField":"value"}',
        ]);

        self::assertSame(255, $exitCode);
        self::assertStringContainsString('nonExistingField', $commandTester->getDisplay());
        self::assertSame(0, $this->mappingRepository->get('CommandInvalidPage'), 'No record is created');
    }

    #[Test]
    public function failedOperationInBatchDoesNotStopOtherOperations(): void
    {
        $commandTester = $this->getCommandTester(new CreateCommandController('interest:create'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'ignored',
            '--batch' => true,
            '--data' => json_encode([
                'CommandInvalidBatchPage' => ['title' => 'Invalid', 'pid' => 'Dummy1234Page', 'nonExistingField' => 1],
                'CommandValidBatchPage' => ['title' => 'Valid', 'pid' => 'Dummy1234Page'],
            ]),
        ]);

        self::assertSame(255, $exitCode);
        self::assertSame('Valid', $this->getRecordByRemoteId('pages', 'CommandValidBatchPage')['title']);
    }

    #[Test]
    public function unsupportedWorkspaceIsRejected(): void
    {
        $commandTester = $this->getCommandTester(new CreateCommandController('interest:create'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'CommandWorkspacePage',
            'language' => '',
            'workspace' => 'draft',
            '--data' => '{"title":"Created by command","pid":"Dummy1234Page"}',
        ]);

        self::assertSame(255, $exitCode);
        self::assertFalse($this->mappingRepository->exists('CommandWorkspacePage'), 'No record is created');
    }
}
