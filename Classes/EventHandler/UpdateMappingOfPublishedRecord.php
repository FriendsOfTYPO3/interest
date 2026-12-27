<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\EventHandler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\RelationSortingAsMetaData;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Workspace\PublishedRecordProcessor;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Workspaces\Event\AfterRecordPublishedEvent;

/**
 * When a record is published, information about the draft applies to the live record.
 */
#[AsEventListener(
    identifier: 'interest/update-mapping-of-published-record',
    event: AfterRecordPublishedEvent::class
)]
class UpdateMappingOfPublishedRecord
{
    public function __construct(
        private readonly RemoteIdMappingRepository $mappingRepository,
        private readonly PendingRelationsRepository $pendingRelationsRepository,
        private readonly PublishedRecordProcessor $publishedRecordProcessor
    ) {
    }

    public function __invoke(AfterRecordPublishedEvent $event): void
    {
        $remoteId = $this->mappingRepository->getRemoteId($event->getTable(), $event->getRecordId());

        if ($remoteId === false) {
            return;
        }

        $remoteId = (string)$remoteId;

        // The live record has changed, so the next operation must be executed even if the data is the same.
        $this->mappingRepository->clearHash($remoteId);

        $this->pendingRelationsRepository->publish(
            $event->getTable(),
            $event->getRecordId(),
            $event->getWorkspaceId()
        );

        $sortingIntentKey = RelationSortingAsMetaData::getMetaDataKey($event->getWorkspaceId());

        $sortingIntent = $this->mappingRepository->getMetaDataValue($remoteId, $sortingIntentKey);

        if ($sortingIntent !== null) {
            $this->mappingRepository->setMetaDataValue(
                $remoteId,
                RelationSortingAsMetaData::getMetaDataKey(0),
                $sortingIntent
            );
            $this->mappingRepository->setMetaDataValue($remoteId, $sortingIntentKey, null);
        }

        $this->publishedRecordProcessor->add($remoteId);
    }
}
