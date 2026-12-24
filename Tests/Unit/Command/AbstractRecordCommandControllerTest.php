<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\Command;

use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\Database\RelationHandlerWithoutReferenceIndex;
use FriendsOfTYPO3\Interest\Tests\Unit\Command\Fixtures\RecordCommandControllerFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class AbstractRecordCommandControllerTest extends UnitTestCase
{
    protected RecordCommandControllerFixture $subject;

    protected CommandTester $commandTester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new RecordCommandControllerFixture('interest:test');

        $this->commandTester = new CommandTester($this->subject);
    }

    protected function tearDown(): void
    {
        Context::setDisableReferenceIndex(false);

        unset($GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][RelationHandler::class]);

        parent::tearDown();
    }

    public static function interactiveDataProvider(): array
    {
        return [
            'interactive' => [true],
            'non-interactive' => [false],
        ];
    }

    #[Test]
    #[DataProvider('interactiveDataProvider')]
    public function dataIsKeyedByRemoteId(bool $interactive): void
    {
        $this->commandTester->execute(
            [
                'remoteId' => 'remoteId1',
                '--data' => '{"title":"Title"}',
            ],
            ['interactive' => $interactive]
        );

        self::assertSame(['remoteId1' => ['title' => 'Title']], $this->subject->data);
    }

    #[Test]
    #[DataProvider('interactiveDataProvider')]
    public function batchDataIsUsedAsIs(bool $interactive): void
    {
        $this->commandTester->execute(
            [
                'remoteId' => 'ignored',
                '--batch' => true,
                '--data' => '{"remoteId1":{"title":"Title 1"},"remoteId2":{"title":"Title 2"}}',
            ],
            ['interactive' => $interactive]
        );

        self::assertSame(
            [
                'remoteId1' => ['title' => 'Title 1'],
                'remoteId2' => ['title' => 'Title 2'],
            ],
            $this->subject->data
        );
    }

    #[Test]
    #[DataProvider('interactiveDataProvider')]
    public function dataIsReadFromInputStream(bool $interactive): void
    {
        $this->commandTester->setInputs(['{"title":"Title from stream"}']);

        $this->commandTester->execute(
            ['remoteId' => 'remoteId1'],
            ['interactive' => $interactive]
        );

        self::assertSame(['remoteId1' => ['title' => 'Title from stream']], $this->subject->data);
    }

    #[Test]
    public function dataOptionTakesPrecedenceOverInputStream(): void
    {
        $this->commandTester->setInputs(['{"title":"Title from stream"}']);

        $this->commandTester->execute([
            'remoteId' => 'remoteId1',
            '--data' => '{"title":"Title from option"}',
        ]);

        self::assertSame(['remoteId1' => ['title' => 'Title from option']], $this->subject->data);
    }

    #[Test]
    public function invalidDataThrowsException(): void
    {
        $this->expectException(InvalidOptionException::class);
        $this->expectExceptionCode(1634238071534);

        $this->commandTester->execute([
            'remoteId' => 'remoteId1',
            '--data' => '{invalid',
        ]);
    }

    #[Test]
    #[DataProvider('interactiveDataProvider')]
    public function metaDataIsDecoded(bool $interactive): void
    {
        $this->commandTester->execute(
            [
                'remoteId' => 'remoteId1',
                '--data' => '{}',
                '--metaData' => '{"key":"value"}',
            ],
            ['interactive' => $interactive]
        );

        self::assertSame(['key' => 'value'], $this->subject->metaData);
    }

    #[Test]
    public function invalidMetaDataThrowsException(): void
    {
        $this->expectException(InvalidOptionException::class);
        $this->expectExceptionCode(1634238294734);

        $this->commandTester->execute([
            'remoteId' => 'remoteId1',
            '--data' => '{}',
            '--metaData' => '{invalid',
        ]);
    }

    #[Test]
    public function referenceIndexIsEnabledByDefault(): void
    {
        $this->commandTester->execute([
            'remoteId' => 'remoteId1',
            '--data' => '{}',
        ]);

        self::assertFalse(Context::isDisableReferenceIndex());
        self::assertArrayNotHasKey(
            RelationHandler::class,
            $GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'] ?? []
        );
    }

    #[Test]
    #[DataProvider('interactiveDataProvider')]
    public function disableReferenceIndexOptionReplacesRelationHandler(bool $interactive): void
    {
        $this->commandTester->execute(
            [
                'remoteId' => 'remoteId1',
                '--data' => '{}',
                '--disableReferenceIndex' => true,
            ],
            ['interactive' => $interactive]
        );

        self::assertTrue(Context::isDisableReferenceIndex());
        self::assertSame(
            RelationHandlerWithoutReferenceIndex::class,
            $GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][RelationHandler::class]['className'] ?? null
        );
    }
}
