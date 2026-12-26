<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\Message\RelationFieldValueMessage;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Check datamap fields keeping foreign relations and send a RelationFieldValueMessage for each. After process_datamap
 * the values can be used to compare what is actually stored in the database, and we can delete removed values.
 */
#[AsEventListener(
    identifier: 'registerValuesOfRelationFields',
    event: RecordOperationInvocationEvent::class,
    before: 'addResolvedPendingRelationsToDataHandler'
)]
class RegisterValuesOfRelationFields implements RecordOperationEventHandlerInterface
{
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if (!($event->getRecordOperation() instanceof UpdateRecordOperation)) {
            return;
        }

        $recordOperation = $event->getRecordOperation();

        foreach ($recordOperation->getDataHandler()->datamap[$recordOperation->getTable()] as $id => $data) {
            foreach ($data as $field => $value) {
                $tcaFieldConf = $this->getTcaFieldConfigurationAndRespectColumnOverrides($recordOperation, $field);

                if ($tcaFieldConf['foreign_field'] ?? false) {
                    $recordOperation->dispatchMessage(
                        new RelationFieldValueMessage(
                            $recordOperation->getTable(),
                            $field,
                            $id,
                            $value
                        )
                    );
                }
            }
        }
    }

    /**
     * Wrapper for TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(). Mockable in testing.
     *
     * @param AbstractRecordOperation $recordOperation
     * @param string $field
     * @return array
     * @internal
     */
    public function getTcaFieldConfigurationAndRespectColumnOverrides(
        AbstractRecordOperation $recordOperation,
        string $field
    ): array {
        return TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(
            $recordOperation->getTable(),
            $field,
            $recordOperation->getDataForDataHandler(),
            $recordOperation->getRemoteId()
        );
    }
}
