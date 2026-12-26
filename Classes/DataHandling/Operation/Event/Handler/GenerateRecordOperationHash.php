<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Sets the uniqueness hash of the record operation. E.g. used to stop if repeating an operation.
 *
 * @see StopIfRepeatingPreviousRecordOperation
 */
#[AsEventListener(
    identifier: 'generateRecordOperationHash',
    event: RecordOperationSetupEvent::class,
    before: 'stopIfRepeatingPreviousRecord'
)]
class GenerateRecordOperationHash implements RecordOperationEventHandlerInterface
{
    /**
     * @inheritDoc
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        $event->getRecordOperation()->setHash(
            md5($event->getRecordOperation()::class . serialize($event->getRecordOperation()->getArguments()))
        );
    }
}
