<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Relations in group fields allowing multiple tables must be stored with table prefix, e.g. "pages_4", as TYPO3 reads
 * a UID without prefix as a record in the first allowed table.
 *
 * Uses the field tt_content.tx_interesttest_relations from the interest_test fixture extension. It allows relations to
 * pages and tt_content.
 */
class MultipleTableRelationTest extends AbstractRecordOperationFunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'friendsoftypo3/interest',
        __DIR__ . '/../../Fixtures/Extensions/interest_test',
    ];

    public static function relationsDataProvider(): array
    {
        // "Dummy1234Page" is mapped to pages:4 and "ContentElement" to tt_content:297.
        return [
            'first allowed table first' => [
                'MultipleTableRelationContent1',
                ['Dummy1234Page', 'ContentElement'],
                'pages_4,tt_content_297',
            ],
            'second allowed table first' => [
                'MultipleTableRelationContent2',
                ['ContentElement', 'Dummy1234Page'],
                'tt_content_297,pages_4',
            ],
        ];
    }

    /**
     * Remote IDs differ between data sets, as RemoteIdMappingRepository caches mappings between tests.
     *
     * @param string $remoteId
     * @param string[] $relatedRemoteIds
     * @param string $expectedValue
     */
    #[Test]
    #[DataProvider('relationsDataProvider')]
    public function relationsAreStoredWithCorrectTable(
        string $remoteId,
        array $relatedRemoteIds,
        string $expectedValue
    ): void
    {
        $this->createRecord('tt_content', $remoteId, [
            'pid' => 'RootPage',
            'CType' => 'text',
            'tx_interesttest_relations' => $relatedRemoteIds,
        ]);

        self::assertSame(
            $expectedValue,
            $this->getFieldValue('tt_content', $remoteId, 'tx_interesttest_relations')
        );
    }
}
