<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Domain\Repository;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class RemoteIdMappingRepositoryTest extends FunctionalTestCase
{
    private const TIMESTAMP = 1000;

    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    protected RemoteIdMappingRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        $connection = $this
            ->getConnectionPool()
            ->getConnectionForTable(RemoteIdMappingRepository::TABLE_NAME);

        foreach (
            [
                ['remote_id' => 'Before', 'touched' => self::TIMESTAMP - 1, 'manual' => 0],
                ['remote_id' => 'Same', 'touched' => self::TIMESTAMP, 'manual' => 0],
                ['remote_id' => 'After', 'touched' => self::TIMESTAMP + 1, 'manual' => 0],
                ['remote_id' => 'ManualBefore', 'touched' => self::TIMESTAMP - 1, 'manual' => 1],
                ['remote_id' => 'ManualAfter', 'touched' => self::TIMESTAMP + 1, 'manual' => 1],
            ] as $row
        ) {
            $connection->insert(RemoteIdMappingRepository::TABLE_NAME, $row);
        }
    }

    #[Test]
    public function findAllTouchedSinceReturnsRemoteIdsTouchedAtOrAfterTimestamp(): void
    {
        self::assertEqualsCanonicalizing(
            ['Same', 'After'],
            $this->subject->findAllTouchedSince(self::TIMESTAMP),
            'Manual remote IDs are excluded'
        );

        self::assertEqualsCanonicalizing(
            ['Same', 'After', 'ManualAfter'],
            $this->subject->findAllTouchedSince(self::TIMESTAMP, false),
            'Manual remote IDs are included'
        );
    }

    #[Test]
    public function findAllUntouchedSinceReturnsRemoteIdsTouchedBeforeTimestamp(): void
    {
        self::assertEqualsCanonicalizing(
            ['Before'],
            $this->subject->findAllUntouchedSince(self::TIMESTAMP),
            'Manual remote IDs are excluded'
        );

        self::assertEqualsCanonicalizing(
            ['Before', 'ManualBefore'],
            $this->subject->findAllUntouchedSince(self::TIMESTAMP, false),
            'Manual remote IDs are included'
        );
    }
}
