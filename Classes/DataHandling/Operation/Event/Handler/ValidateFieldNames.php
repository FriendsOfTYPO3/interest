<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\ConflictException;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Attempts to resolve the storage PID.
 */
#[AsEventListener(
    identifier: 'validateFieldNames',
    event: RecordOperationSetupEvent::class,
    before: 'setContentObjectRendererLanguage'
)]
class ValidateFieldNames implements RecordOperationEventHandlerInterface
{
    /**
     * @inheritDoc
     * @throws ConflictException
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if ($event->getRecordOperation() instanceof DeleteRecordOperation) {
            return;
        }

        $schema = TcaUtility::getSchema($event->getRecordOperation()->getTable());

        $fieldsNotInTca = array_diff_key(
            $event->getRecordOperation()->getDataForDataHandler(),
            array_flip($schema?->getFields()->getNames() ?? [])
        );

        $unknownFields = array_diff(array_keys($fieldsNotInTca), ['pid']);

        if ($unknownFields !== []) {
            throw new ConflictException(
                'Unknown field(s) in field list: ' . implode(', ', $unknownFields),
                1634119601036
            );
        }
    }
}
