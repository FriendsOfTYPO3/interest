<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation;

use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;

/**
 * Relations to records that don't exist yet are stored as pending relations. They are added when the related record
 * is created. Relations the field already has must be kept.
 */
class PendingRelationResolutionTest extends AbstractRecordOperationFunctionalTestCase
{
    /**
     * The interest_test fixture extension adds tt_content.tx_interesttest_relations, which allows relations to pages
     * and tt_content.
     */
    protected array $testExtensionsToLoad = [
        'friendsoftypo3/interest',
        __DIR__ . '/../../Fixtures/Extensions/interest_test',
    ];

    /**
     * tt_content.pages relates to another table (pages).
     */
    #[Test]
    public function resolvedRelationsToOtherTableAreAddedToExistingRelations(): void
    {
        $this->createRecord('tt_content', 'PendingRelationContent', [
            'pid' => 'RootPage',
            'CType' => 'text',
            'pages' => ['Dummy1234Page', 'PendingRelationPageA', 'PendingRelationPageB'],
        ]);

        self::assertSame('4', $this->getFieldValue('tt_content', 'PendingRelationContent', 'pages'));

        $pageA = $this->createRecord('pages', 'PendingRelationPageA', ['pid' => 'RootPage', 'title' => 'Page A']);

        self::assertSame(
            '4,' . $pageA,
            $this->getFieldValue('tt_content', 'PendingRelationContent', 'pages'),
            'The relation to page A is added to the existing relation'
        );

        $pageB = $this->createRecord('pages', 'PendingRelationPageB', ['pid' => 'RootPage', 'title' => 'Page B']);

        self::assertSame(
            '4,' . $pageA . ',' . $pageB,
            $this->getFieldValue('tt_content', 'PendingRelationContent', 'pages'),
            'The relation to page B is added to the existing relations'
        );

        self::assertSame([], $this->getPendingRelationRemoteIds('tt_content', 'PendingRelationContent'));
    }

    /**
     * tt_content.records relates to the same table (tt_content).
     */
    #[Test]
    public function resolvedRelationsToSameTableAreAddedToExistingRelations(): void
    {
        $this->createRecord('tt_content', 'PendingRelationShortcut', [
            'pid' => 'RootPage',
            'CType' => 'shortcut',
            'records' => ['ContentElement', 'PendingRelationTarget'],
        ]);

        self::assertSame('297', $this->getFieldValue('tt_content', 'PendingRelationShortcut', 'records'));

        $target = $this->createRecord('tt_content', 'PendingRelationTarget', [
            'pid' => 'RootPage',
            'CType' => 'text',
            'header' => 'Target',
        ]);

        self::assertSame(
            '297,' . $target,
            $this->getFieldValue('tt_content', 'PendingRelationShortcut', 'records'),
            'The relation to the new content element is added to the existing relation'
        );

        self::assertSame([], $this->getPendingRelationRemoteIds('tt_content', 'PendingRelationShortcut'));
    }

    /**
     * tt_content.tx_interesttest_relations relates to multiple tables, so relations are stored with table prefix.
     */
    #[Test]
    public function resolvedRelationsInFieldWithMultipleTablesAreAddedWithTablePrefix(): void
    {
        $this->createRecord('tt_content', 'PendingRelationMultipleTables', [
            'pid' => 'RootPage',
            'CType' => 'text',
            'tx_interesttest_relations' => ['Dummy1234Page', 'PendingRelationMultipleTablesTarget'],
        ]);

        self::assertSame(
            'pages_4',
            $this->getFieldValue('tt_content', 'PendingRelationMultipleTables', 'tx_interesttest_relations')
        );

        $target = $this->createRecord('tt_content', 'PendingRelationMultipleTablesTarget', [
            'pid' => 'RootPage',
            'CType' => 'text',
            'header' => 'Target',
        ]);

        self::assertSame(
            'pages_4,tt_content_' . $target,
            $this->getFieldValue('tt_content', 'PendingRelationMultipleTables', 'tx_interesttest_relations'),
            'The relation to the content element is added with table prefix to the existing relation'
        );

        self::assertSame([], $this->getPendingRelationRemoteIds('tt_content', 'PendingRelationMultipleTables'));
    }

    /**
     * @return string[] Remote IDs the record is still waiting for.
     */
    protected function getPendingRelationRemoteIds(string $table, string $remoteId): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable(PendingRelationsRepository::TABLE_NAME);

        return $queryBuilder
            ->select('remote_id')
            ->from(PendingRelationsRepository::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('table', $queryBuilder->createNamedParameter($table)),
                $queryBuilder->expr()->eq(
                    'record_uid',
                    $queryBuilder->createNamedParameter(
                        (new RemoteIdMappingRepository())->get($remoteId),
                        Connection::PARAM_INT
                    )
                )
            )
            ->executeQuery()
            ->fetchFirstColumn();
    }
}
