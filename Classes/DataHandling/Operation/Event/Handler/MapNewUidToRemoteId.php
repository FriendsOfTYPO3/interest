<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Sets the UID in the operation if it was successful.
 */
#[AsEventListener(
    identifier: 'mapNewUidToRemoteId',
    event: RecordOperationInvocationEvent::class,
    before: 'persistPendingRelationInformation'
)]
class MapNewUidToRemoteId implements RecordOperationEventHandlerInterface
{
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        $recordOperation = $event->getRecordOperation();

        if (
            $recordOperation instanceof DeleteRecordOperation
            || !$recordOperation->isSuccessful()
        ) {
            return;
        }

        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        if (
            $this instanceof CreateRecordOperation
            || (
                // The UID might have been set by another operation already (e.g. a file), but not added to mapping.
                !$mappingRepository->exists($recordOperation->getRemoteId())
                && $recordOperation->getUid() > 0
            )
        ) {
            $mappingRepository->add(
                $recordOperation->getRemoteId(),
                $recordOperation->getTable(),
                // This assumes we have only done a single operation and there is only one NEW key.
                // The UID might have been set by another operation already, even though this is CreateRecordOperation.
                $recordOperation->getUid(),
                $recordOperation
            );

            $recordOperation->setUid(
                $mappingRepository->get(
                    $recordOperation->getRecordRepresentation()->getRecordInstanceIdentifier()->getRemoteIdWithAspects()
                )
            );
        } else {
            $mappingRepository->update($recordOperation);
        }
    }
}
