<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\UpdateCommandController;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\NotFoundException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class UpdateCommandControllerTest extends AbstractCommandControllerFunctionalTestCase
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
    public function updatesRecord(bool $interactive): void
    {
        $commandTester = $this->getCommandTester(new UpdateCommandController('interest:update'));

        $exitCode = $commandTester->execute(
            [
                'endpoint' => 'pages',
                'remoteId' => 'Dummy1234Page',
                '--data' => '{"title":"Updated by command"}',
            ],
            ['interactive' => $interactive]
        );

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertSame('Updated by command', $this->getRecordByRemoteId('pages', 'Dummy1234Page')['title']);
    }

    #[Test]
    public function updatesContentRecord(): void
    {
        $commandTester = $this->getCommandTester(new UpdateCommandController('interest:update'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'tt_content',
            'remoteId' => 'ContentElement',
            '--data' => '{"header":"Updated header"}',
        ]);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertSame('Updated header', $this->getRecordByRemoteId('tt_content', 'ContentElement')['header']);
    }

    #[Test]
    public function updatesRecordsInBatch(): void
    {
        $commandTester = $this->getCommandTester(new UpdateCommandController('interest:update'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'ignored',
            '--batch' => true,
            '--data' => json_encode([
                'Dummy12Page' => ['title' => 'Batch title 1'],
                'Dummy15' => ['title' => 'Batch title 2'],
            ]),
        ]);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertSame('Batch title 1', $this->getRecordByRemoteId('pages', 'Dummy12Page')['title']);
        self::assertSame('Batch title 2', $this->getRecordByRemoteId('pages', 'Dummy15')['title']);
    }

    #[Test]
    public function nonExistingRemoteIdThrowsException(): void
    {
        $commandTester = $this->getCommandTester(new UpdateCommandController('interest:update'));

        $this->expectException(NotFoundException::class);

        $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'CommandNonExistingPage',
            '--data' => '{"title":"Title"}',
        ]);
    }

    #[Test]
    public function nonExistingRecordIsCreatedWithCreateOption(): void
    {
        $commandTester = $this->getCommandTester(new UpdateCommandController('interest:update'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'CommandCreatedByUpdatePage',
            '--create' => true,
            '--data' => '{"title":"Created by update command","pid":"Dummy1234Page"}',
        ]);

        self::assertSame(0, $exitCode, $commandTester->getDisplay());

        self::assertSame(
            'Created by update command',
            $this->getRecordByRemoteId('pages', 'CommandCreatedByUpdatePage')['title']
        );
    }

    #[Test]
    public function failedOperationReturnsErrorCode(): void
    {
        $commandTester = $this->getCommandTester(new UpdateCommandController('interest:update'));

        $exitCode = $commandTester->execute([
            'endpoint' => 'pages',
            'remoteId' => 'Dummy1234Page',
            '--data' => '{"nonExistingField":"value"}',
        ]);

        self::assertSame(255, $exitCode);
        self::assertStringContainsString('nonExistingField', $commandTester->getDisplay());
    }
}
