<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Simply sets the language in the ContentObjectRenderer's data array.
 */
#[AsEventListener(
    identifier: 'applyFieldDataTransformations',
    event: RecordOperationSetupEvent::class,
    before: 'sanitizeFieldValues'
)]
class ApplyFieldDataTransformations implements RecordOperationEventHandlerInterface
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

        $settings = $recordOperation->getSettings();

        foreach (
            $settings['transformations.'][$recordOperation->getTable() . '.'] ?? [] as $fieldName => $configuration
        ) {
            $fieldName = substr((string)$fieldName, 0, -1);

            $recordOperation->setDataFieldForDataHandler(
                $fieldName,
                $recordOperation->getContentObjectRenderer()->stdWrap(
                    $recordOperation->getDataForDataHandler()[$fieldName] ?? '',
                    $configuration
                )
            );
        }
    }
}
