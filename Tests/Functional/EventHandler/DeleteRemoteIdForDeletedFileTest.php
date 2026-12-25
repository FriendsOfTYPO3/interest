<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\EventHandler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation\AbstractRecordOperationFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class DeleteRemoteIdForDeletedFileTest extends AbstractRecordOperationFunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    #[Test]
    public function remoteIdIsRemovedWhenFileIsDeleted(): void
    {
        (new CreateRecordOperation(
            new RecordRepresentation(
                [
                    'fileData' => base64_encode('File content'),
                    'name' => 'deletedFile.txt',
                ],
                new RecordInstanceIdentifier('sys_file', 'DeletedFile')
            )
        ))();

        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        $fileUid = $mappingRepository->get('DeletedFile');

        self::assertGreaterThan(0, $fileUid, 'File has remote ID');

        // Deleted directly, not through the extension.
        GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject($fileUid)->delete();

        self::assertFalse($mappingRepository->exists('DeletedFile'), 'Remote ID is removed');
    }
}
