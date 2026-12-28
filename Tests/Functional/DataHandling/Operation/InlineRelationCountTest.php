<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation;

use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use PHPUnit\Framework\Attributes\Test;

/**
 * Tests that the number of child records stored in the parent record is updated when a child record is deleted.
 */
class InlineRelationCountTest extends AbstractRecordOperationFunctionalTestCase
{
    /**
     * The interest_test fixture extension adds tt_content.tx_interesttest_children, which has the type "inline".
     */
    protected array $testExtensionsToLoad = [
        'friendsoftypo3/interest',
        __DIR__ . '/../../Fixtures/Extensions/interest_test',
    ];

    #[Test]
    public function countInInlineFieldIsUpdatedWhenDeletingChildRecord(): void
    {
        $this->createRecord('tt_content', 'InlineParent', [
            'pid' => 'RootPage',
            'CType' => 'text',
            'tx_interesttest_children' => ['InlineChildA', 'InlineChildB'],
        ]);

        foreach (['InlineChildA', 'InlineChildB'] as $remoteId) {
            $this->createRecord('tt_content', $remoteId, [
                'pid' => 'RootPage',
                'CType' => 'text',
                'tx_interesttest_parent' => 'InlineParent',
                'tx_interesttest_parent_table' => 'tt_content',
            ]);
        }

        self::assertSame('2', $this->getFieldValue('tt_content', 'InlineParent', 'tx_interesttest_children'));

        $this->deleteRecord('tt_content', 'InlineChildA');

        self::assertSame('1', $this->getFieldValue('tt_content', 'InlineParent', 'tx_interesttest_children'));

        $this->deleteRecord('tt_content', 'InlineChildB');

        self::assertSame('0', $this->getFieldValue('tt_content', 'InlineParent', 'tx_interesttest_children'));
    }

    /**
     * Fields for images and other files have the type "file".
     */
    #[Test]
    public function countInFileFieldIsUpdatedWhenDeletingFileReference(): void
    {
        $this->createRecord('sys_file', 'CountFile', [
            'fileData' => base64_encode((string)file_get_contents(__DIR__ . '/../../Fixtures/Image.jpg')),
            'name' => 'CountFile.jpg',
        ]);

        $this->createRecord('tt_content', 'FileParent', [
            'pid' => 'RootPage',
            'CType' => 'textmedia',
            'image' => ['ImageA', 'ImageB'],
            'assets' => ['Asset'],
        ]);

        foreach (['ImageA' => 'image', 'ImageB' => 'image', 'Asset' => 'assets'] as $remoteId => $field) {
            $this->createRecord('sys_file_reference', $remoteId, [
                'pid' => 'RootPage',
                'uid_local' => 'CountFile',
                'uid_foreign' => 'FileParent',
                'tablenames' => 'tt_content',
                'fieldname' => $field,
            ]);
        }

        self::assertSame('2', $this->getFieldValue('tt_content', 'FileParent', 'image'));

        $this->deleteRecord('sys_file_reference', 'ImageA');

        self::assertSame('1', $this->getFieldValue('tt_content', 'FileParent', 'image'));
        self::assertSame('1', $this->getFieldValue('tt_content', 'FileParent', 'assets'), 'Other field is not changed');
    }

    /**
     * Any content element could be a child record, as there is an inline field relating to the table.
     */
    #[Test]
    public function recordWithoutParentIsDeleted(): void
    {
        $this->createRecord('tt_content', 'NoParent', [
            'pid' => 'RootPage',
            'CType' => 'text',
            'header' => 'NoParent',
        ]);

        $this->deleteRecord('tt_content', 'NoParent');

        self::assertSame(
            0,
            $this->getConnectionPool()->getConnectionForTable('tt_content')->count(
                '*',
                'tt_content',
                ['header' => 'NoParent', 'deleted' => 0]
            )
        );
    }

    protected function deleteRecord(string $table, string $remoteId): void
    {
        (new DeleteRecordOperation(
            new RecordRepresentation([], new RecordInstanceIdentifier($table, $remoteId))
        ))();
    }
}
