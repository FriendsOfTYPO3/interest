<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Tests remote IDs that are numbers instead of strings, as they are when a JSON client sends numeric remote IDs.
 */
class NumericRemoteIdTest extends AbstractRecordOperationFunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    public static function numericRemoteIdDataProvider(): array
    {
        return [
            'pid' => [
                81001,
                'pid',
                ['pid' => 81001],
            ],
            'relation field' => [
                81002,
                'pages',
                ['pid' => 'RootPage', 'pages' => 81002],
            ],
            'relation field with array' => [
                81003,
                'pages',
                ['pid' => 'RootPage', 'pages' => [81003]],
            ],
        ];
    }

    #[Test]
    #[DataProvider('numericRemoteIdDataProvider')]
    public function numericRemoteIdIsResolved(int $pageRemoteId, string $field, array $contentData): void
    {
        $pageUid = $this->createRecord('pages', (string)$pageRemoteId, [
            'pid' => 'RootPage',
            'title' => 'Page with numeric remote ID',
        ]);

        $contentRemoteId = 'NumericRemoteIdContent' . $pageRemoteId;

        $this->createRecord('tt_content', $contentRemoteId, array_merge(
            [
                'CType' => 'text',
                'header' => 'Content with relation to numeric remote ID',
            ],
            $contentData
        ));

        self::assertSame((string)$pageUid, $this->getFieldValue('tt_content', $contentRemoteId, $field));
    }
}
