<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\PruneCommandController;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;

class PruneCommandControllerTest extends AbstractCommandControllerFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->setTouched(time());
    }

    #[Test]
    public function onlyOutdatedRecordsAreDeleted(): void
    {
        $uid = $this->mappingRepository->get('ContentElement2');

        $this->setTouched(time() - 3 * 86400, 'ContentElement');
        $this->setTouched(time() - 86400, 'ContentElement2');

        [$exitCode, $display] = $this->executeCommand(['--untouched-since' => '2 days ago']);

        self::assertSame(Command::SUCCESS, $exitCode, $display);
        self::assertStringContainsString('Deleted 1 records.', $display);
        self::assertFalse($this->isMapped('ContentElement'));
        self::assertTrue($this->isMapped('ContentElement2'));
        self::assertGreaterThan(0, $uid);
    }

    #[Test]
    public function recordWithNumericRemoteIdIsDeleted(): void
    {
        $this
            ->getConnectionPool()
            ->getConnectionForTable(RemoteIdMappingRepository::TABLE_NAME)
            ->update(
                RemoteIdMappingRepository::TABLE_NAME,
                ['remote_id' => '123', 'touched' => 0, 'manual' => 0],
                ['remote_id' => 'ContentElement']
            );

        [$exitCode, $display] = $this->executeCommand(['--untouched-since' => '2 days ago']);

        self::assertSame(Command::SUCCESS, $exitCode, $display);
        self::assertFalse($this->isMapped('123'));
    }

    #[Test]
    public function onlyRecordsInTableAreDeleted(): void
    {
        $this->setTouched(time() - 3 * 86400, 'ContentElement');
        $this->setTouched(time() - 3 * 86400, 'Dummy1234Page');

        $this->executeCommand(['--untouched-since' => '2 days ago', '--table' => ['tt_content']]);

        self::assertFalse($this->isMapped('ContentElement'));
        self::assertTrue($this->isMapped('Dummy1234Page'));
    }

    #[Test]
    public function pagesAreDeletedAfterTheirSubpages(): void
    {
        foreach (['Dummy12Page', 'Dummy123Page', 'Dummy1234Page'] as $remoteId) {
            $this->setTouched(time() - 3 * 86400, $remoteId);
        }

        [$exitCode, $display] = $this->executeCommand(['--untouched-since' => '2 days ago']);

        self::assertSame(Command::SUCCESS, $exitCode, $display);

        foreach (['Dummy12Page', 'Dummy123Page', 'Dummy1234Page'] as $remoteId) {
            self::assertFalse($this->isMapped($remoteId), $remoteId);
        }
    }

    #[Test]
    public function manualMappingsAreKept(): void
    {
        $this->setTouched(time() - 3 * 86400, 'ContentElement', 1);

        [, $display] = $this->executeCommand(['--untouched-since' => '2 days ago']);

        self::assertStringContainsString('Deleted 0 records.', $display);
        self::assertTrue($this->isMapped('ContentElement'));
    }

    #[Test]
    public function dryRunOnlyListsRecords(): void
    {
        $this->setTouched(time() - 3 * 86400, 'ContentElement');

        [$exitCode, $display] = $this->executeCommand(['--untouched-since' => '2 days ago', '--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('tt_content: ContentElement', $display);
        self::assertStringContainsString('1 records would be deleted.', $display);
        self::assertTrue($this->isMapped('ContentElement'));
    }

    #[Test]
    public function nothingIsDeletedIfMaximumIsExceeded(): void
    {
        $this->setTouched(time() - 3 * 86400);

        [$exitCode, $display] = $this->executeCommand(['--untouched-since' => '2 days ago', '--max' => '2']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('No records have been deleted.', $display);
        self::assertTrue($this->isMapped('ContentElement'));
    }

    public static function invalidOptionsDataProvider(): array
    {
        return [
            'no time' => [[]],
            'not a time' => [['--untouched-since' => 'long ago']],
            'time in the future' => [['--untouched-since' => '2 days']],
            'invalid maximum' => [['--untouched-since' => '1 day ago', '--max' => 'many']],
        ];
    }

    #[Test]
    #[DataProvider('invalidOptionsDataProvider')]
    public function invalidOptionsAreRejected(array $options): void
    {
        $this->setTouched(0);

        [$exitCode] = $this->executeCommand($options);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertTrue($this->isMapped('ContentElement'));
    }

    /**
     * @return array{0: int, 1: string} Exit code and output.
     */
    private function executeCommand(array $input): array
    {
        $commandTester = $this->getCommandTester(new PruneCommandController($this->mappingRepository));

        $exitCode = $commandTester->execute($input);

        return [$exitCode, $commandTester->getDisplay()];
    }

    private function setTouched(int $timestamp, ?string $remoteId = null, int $manual = 0): void
    {
        $this
            ->getConnectionPool()
            ->getConnectionForTable(RemoteIdMappingRepository::TABLE_NAME)
            ->update(
                RemoteIdMappingRepository::TABLE_NAME,
                ['touched' => $timestamp, 'manual' => $manual],
                $remoteId === null ? ['pid' => 0] : ['remote_id' => $remoteId]
            );
    }

    private function isMapped(string $remoteId): bool
    {
        return $this
            ->getConnectionPool()
            ->getConnectionForTable(RemoteIdMappingRepository::TABLE_NAME)
            ->count('*', RemoteIdMappingRepository::TABLE_NAME, ['remote_id' => $remoteId]) === 1;
    }
}
