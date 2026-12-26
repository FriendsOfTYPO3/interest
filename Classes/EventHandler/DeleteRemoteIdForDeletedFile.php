<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\EventHandler;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Resource\Event\AfterFileDeletedEvent;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsEventListener(
    identifier: 'deleteRemoteIdForDeletedFile',
    event: AfterFileDeletedEvent::class
)]
class DeleteRemoteIdForDeletedFile
{
    public function __invoke(AfterFileDeletedEvent $event): void
    {
        static::removeRemoteIdForFile($event->getFile());
    }

    /**
     * Removes the remote ID of the file, if it has one.
     *
     * @param File $file
     */
    public static function removeRemoteIdForFile(FileInterface $file): void
    {
        if (!$file instanceof File) {
            return;
        }

        /** @var RemoteIdMappingRepository $mappingRepository */
        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        $remoteId = $mappingRepository->getRemoteId('sys_file', $file->getUid());

        if ($remoteId !== false) {
            $mappingRepository->remove($remoteId);
        }
    }
}
