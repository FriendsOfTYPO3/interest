<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Unsets fields with null value, so they don't create problems.
 */
#[AsEventListener(
    identifier: 'removeFieldsWithNullValue',
    event: RecordOperationSetupEvent::class,
    before: 'removeEmptyValuesFromRelationFieldArrays'
)]
class RemoveFieldsWithNullValue implements RecordOperationEventHandlerInterface
{
    /**
     * @inheritDoc
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if ($event->getRecordOperation() instanceof DeleteRecordOperation) {
            return;
        }

        $recordOperation = $event->getRecordOperation();

        foreach ($recordOperation->getDataForDataHandler() as $fieldName => $fieldValue) {
            if ($fieldValue === null) {
                $recordOperation->unsetDataField($fieldName);
            }
        }
    }
}
