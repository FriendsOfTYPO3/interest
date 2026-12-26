<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Sets the UID in the operation if it was successful.
 */
#[AsEventListener(
    identifier: 'setUid',
    event: RecordOperationInvocationEvent::class,
    before: 'mapNewUidToRemoteId'
)]
class SetUid implements RecordOperationEventHandlerInterface
{
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if (
            $event->getRecordOperation()->isSuccessful()
            && $event->getRecordOperation() instanceof CreateRecordOperation
            && $event->getRecordOperation()->getUid() === 0
        ) {
            $dataHandler = $event->getRecordOperation()->getDataHandler();

            $event->getRecordOperation()->setUid(
                $dataHandler->substNEWwithIDs[array_key_first($dataHandler->substNEWwithIDs)]
            );
        }
    }
}
