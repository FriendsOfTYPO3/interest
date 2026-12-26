<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\Message\DataHandlerSuccessMessage;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Instructs DataHandler to process the datamap array.
 */
#[AsEventListener(
    identifier: 'processDatamap',
    event: RecordOperationInvocationEvent::class,
    before: 'processUpdatedForeignFieldValues'
)]
class ProcessDatamap implements RecordOperationEventHandlerInterface
{
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if (count($event->getRecordOperation()->getDataHandler()->datamap) === 0) {
            return;
        }

        $event->getRecordOperation()->getDataHandler()->process_datamap();

        $event->getRecordOperation()->dispatchMessage(new DataHandlerSuccessMessage(
            count($event->getRecordOperation()->getDataHandler()->errorLog) === 0
        ));
    }
}
