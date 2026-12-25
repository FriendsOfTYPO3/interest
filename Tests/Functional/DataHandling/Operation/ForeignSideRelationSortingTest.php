<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation;

use PHPUnit\Framework\Attributes\Test;

/**
 * Tests that relations on the foreign side of MM relations are sorted as intended when the related records are created
 * later.
 */
class ForeignSideRelationSortingTest extends AbstractRecordOperationFunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    #[Test]
    public function relationsOnForeignSideAreSortedAsIntended(): void
    {
        $categoryUid = $this->createRecord('sys_category', 'SortingCategory', [
            'pid' => 'RootPage',
            'title' => 'Category',
            'items' => ['SortingContentB', 'SortingContentA'],
        ]);

        $contentUids = [];

        // Content D is related to the category, but not in the category's intended order.
        foreach (['SortingContentA', 'SortingContentD', 'SortingContentB'] as $remoteId) {
            $contentUids[$remoteId] = $this->createRecord('tt_content', $remoteId, [
                'pid' => 'RootPage',
                'CType' => 'text',
                'categories' => ['SortingCategory'],
            ]);
        }

        self::assertSame(
            [
                $contentUids['SortingContentB'],
                $contentUids['SortingContentA'],
                $contentUids['SortingContentD'],
            ],
            $this->getCategoryItemUids($categoryUid),
            'Category items are in intended order, followed by other items'
        );
    }

    #[Test]
    public function relationsFromFieldRelatingToMultipleTablesAreSortedOnForeignSide(): void
    {
        $contentUid = $this->createRecord('tt_content', 'MultipleTableSortingContent', [
            'pid' => 'RootPage',
            'CType' => 'text',
        ]);

        $pageUid = $this->createRecord('pages', 'MultipleTableSortingPage', [
            'pid' => 'RootPage',
            'title' => 'Page',
            'categories' => ['MultipleTableSortingCategoryB', 'MultipleTableSortingCategoryA'],
        ]);

        $categoryUids = [];

        // The content element comes first, so the page is not the first relation in the items field.
        foreach (['MultipleTableSortingCategoryA', 'MultipleTableSortingCategoryB'] as $remoteId) {
            $categoryUids[$remoteId] = $this->createRecord('sys_category', $remoteId, [
                'pid' => 'RootPage',
                'title' => $remoteId,
                'items' => ['MultipleTableSortingContent', 'MultipleTableSortingPage'],
            ]);
        }

        self::assertSame(
            [
                $categoryUids['MultipleTableSortingCategoryB'],
                $categoryUids['MultipleTableSortingCategoryA'],
            ],
            $this->getCategoryUidsOfRecord('pages', $pageUid),
            'Categories of page are in intended order'
        );

        self::assertCount(
            2,
            $this->getCategoryUidsOfRecord('tt_content', $contentUid),
            'Content element is related to both categories'
        );
    }

    /**
     * @return int[] The UIDs of the category's items, in the category's order.
     */
    protected function getCategoryItemUids(int $categoryUid): array
    {
        return $this->getMmUids('uid_foreign', ['uid_local' => $categoryUid], 'sorting');
    }

    /**
     * @return int[] The UIDs of the record's categories, in the record's order.
     */
    protected function getCategoryUidsOfRecord(string $table, int $uid): array
    {
        return $this->getMmUids(
            'uid_local',
            ['uid_foreign' => $uid, 'tablenames' => $table, 'fieldname' => 'categories'],
            'sorting_foreign'
        );
    }

    /**
     * @param array<string, int|string> $where
     * @return int[]
     */
    protected function getMmUids(string $uidField, array $where, string $sortingField): array
    {
        return array_map(
            'intval',
            $this
                ->getConnectionPool()
                ->getConnectionForTable('sys_category_record_mm')
                ->select([$uidField], 'sys_category_record_mm', $where, [], [$sortingField => 'ASC'])
                ->fetchFirstColumn()
        );
    }
}
