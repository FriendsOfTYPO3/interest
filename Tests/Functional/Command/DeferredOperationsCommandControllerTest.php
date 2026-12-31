<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\DeferredOperationsCommandController;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\DeferredRecordOperationException;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\DeferredRecordOperationRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;

class DeferredOperationsCommandControllerTest extends AbstractCommandControllerFunctionalTestCase
{
    private DeferredRecordOperationRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new DeferredRecordOperationRepository();

        $this->deferRecord('OldRecord', 'MissingPage', 40);
        $this->deferRecord('NewRecord', 'MissingPage', 2);
        $this->deferRecord('OtherRecord', 'OtherPage', 3);
    }

    #[Test]
    public function operationsAreListedStartingWithOldest(): void
    {
        [$exitCode, $display] = $this->executeCommand([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertMatchesRegularExpression(
            '/MissingPage +\| 40 days +\| create +\| tt_content +\| OldRecord.*OtherRecord.*NewRecord/s',
            $display
        );
        self::assertStringContainsString('Showing 3 of 3 operations.', $display);
    }

    public static function filterDataProvider(): array
    {
        return [
            'remote ID' => [['--waiting-for' => 'OtherPage'], ['OtherRecord'], 1],
            'age' => [['--older-than' => '30 days ago'], ['OldRecord'], 1],
            'limit' => [['--limit' => 2], ['OldRecord', 'OtherRecord'], 3],
            'all' => [['--waiting-for' => 'MissingPage', '--older-than' => 'yesterday'], ['OldRecord', 'NewRecord'], 2],
        ];
    }

    #[Test]
    #[DataProvider('filterDataProvider')]
    public function listIsFiltered(array $options, array $expectedRemoteIds, int $expectedTotal): void
    {
        [, $display] = $this->executeCommand($options);

        preg_match_all('/\w+Record/', $display, $matches);

        self::assertSame($expectedRemoteIds, $matches[0]);
        self::assertStringContainsString(
            'Showing ' . count($expectedRemoteIds) . ' of ' . $expectedTotal . ' operations.',
            $display
        );
    }

    #[Test]
    public function onlyOldOperationsAreDeleted(): void
    {
        [$exitCode, $display] = $this->executeCommand(['--delete' => true, '--older-than' => '30 days ago']);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('Deleted 1 operations.', $display);
        self::assertSame(2, $this->repository->countAll());
        self::assertSame(0, $this->repository->countAll(time() - 30 * 86400));
    }

    public static function invalidTimeDataProvider(): array
    {
        return [
            'no time' => [[]],
            'not a time' => [['--older-than' => 'long ago']],
            'in the future' => [['--older-than' => '30 days']],
        ];
    }

    #[Test]
    #[DataProvider('invalidTimeDataProvider')]
    public function deletingRequiresTimeInThePast(array $options): void
    {
        [$exitCode] = $this->executeCommand(['--delete' => true] + $options);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertSame(3, $this->repository->countAll());
    }

    #[Test]
    public function emptyListIsExplained(): void
    {
        [$exitCode, $display] = $this->executeCommand(['--waiting-for' => 'RootPage']);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('No deferred operations found.', $display);
    }

    /**
     * @return array{0: int, 1: string} Exit code and output.
     */
    private function executeCommand(array $input): array
    {
        $commandTester = $this->getCommandTester(new DeferredOperationsCommandController($this->repository));

        $exitCode = $commandTester->execute($input);

        return [$exitCode, $commandTester->getDisplay()];
    }

    private function deferRecord(string $remoteId, string $missingRemoteId, int $ageInDays): void
    {
        try {
            (new CreateRecordOperation(
                new RecordRepresentation(
                    ['pid' => $missingRemoteId, 'CType' => 'text'],
                    new RecordInstanceIdentifier('tt_content', $remoteId)
                )
            ))();

            self::fail('Operation is not deferred.');
        } catch (DeferredRecordOperationException $exception) {
            self::assertSame($missingRemoteId, $exception->getDependentRemoteId());
        }

        $operations = $this->repository->findAll(100);

        $this
            ->getConnectionPool()
            ->getConnectionForTable(DeferredRecordOperationRepository::TABLE_NAME)
            ->update(
                DeferredRecordOperationRepository::TABLE_NAME,
                // A few hours more, so the age in days is also correct if daylight saving time has started or ended.
                ['crdate' => $GLOBALS['EXEC_TIME'] - $ageInDays * 86400 - 10800],
                ['uid' => max(array_column($operations, 'uid'))]
            );
    }
}
