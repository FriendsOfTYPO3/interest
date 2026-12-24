<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\ClearRecordHashCommandController;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\Test;

class ClearRecordHashCommandControllerTest extends AbstractCommandControllerFunctionalTestCase
{
    private const HASH = '0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->getConnectionPool()
            ->getQueryBuilderForTable(RemoteIdMappingRepository::TABLE_NAME)
            ->update(RemoteIdMappingRepository::TABLE_NAME)
            ->set('record_hash', self::HASH)
            ->executeStatement();
    }

    #[Test]
    public function clearsHashOfAllRecords(): void
    {
        $mappingCount = count($this->getHashesByRemoteId());

        $commandTester = $this->getCommandTester(new ClearRecordHashCommandController('interest:clearhash'));

        $exitCode = $commandTester->execute([]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Cleared hash in ' . $mappingCount . ' rows.', $commandTester->getDisplay());
        $hashes = $this->getHashesByRemoteId();

        self::assertSame(array_fill_keys(array_keys($hashes), ''), $hashes, 'No mapping has a hash');
    }

    #[Test]
    public function clearsHashOfOneRemoteId(): void
    {
        $commandTester = $this->getCommandTester(new ClearRecordHashCommandController('interest:clearhash'));

        $exitCode = $commandTester->execute(['remoteId' => 'Dummy12Page']);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Cleared hash in 1 rows.', $commandTester->getDisplay());

        $hashes = $this->getHashesByRemoteId();

        self::assertSame('', $hashes['Dummy12Page']);
        self::assertSame(self::HASH, $hashes['Dummy123Page'], 'Remote IDs only starting with the argument are kept');
    }

    #[Test]
    public function clearsHashOfRemoteIdsContainingString(): void
    {
        $commandTester = $this->getCommandTester(new ClearRecordHashCommandController('interest:clearhash'));

        $exitCode = $commandTester->execute(['remoteId' => 'ContentElement', '--contains' => true]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Cleared hash in 4 rows.', $commandTester->getDisplay());

        $hashes = $this->getHashesByRemoteId();

        foreach (
            [
                'ContentElement',
                'ContentElement2',
                'TranslatedContentElement',
                'TranslatedContentElement|||L1',
            ] as $remoteId
        ) {
            self::assertSame('', $hashes[$remoteId], 'Hash of "' . $remoteId . '" is cleared');
        }

        self::assertSame(self::HASH, $hashes['RootPage']);
        self::assertSame(self::HASH, $hashes['MultipleReferences']);
    }

    #[Test]
    public function wildcardCharactersInRemoteIdAreMatchedLiterally(): void
    {
        $commandTester = $this->getCommandTester(new ClearRecordHashCommandController('interest:clearhash'));

        $exitCode = $commandTester->execute(['remoteId' => '%', '--contains' => true]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Cleared hash in 0 rows.', $commandTester->getDisplay());
    }

    /**
     * @return array<string, string> Record hashes keyed by remote ID.
     */
    protected function getHashesByRemoteId(): array
    {
        $rows = $this
            ->getConnectionPool()
            ->getConnectionForTable(RemoteIdMappingRepository::TABLE_NAME)
            ->select(['remote_id', 'record_hash'], RemoteIdMappingRepository::TABLE_NAME)
            ->fetchAllAssociative();

        return array_column($rows, 'record_hash', 'remote_id');
    }
}
