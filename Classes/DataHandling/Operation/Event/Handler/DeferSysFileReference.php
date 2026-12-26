<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Defers a sys_file_reference operation if the local file has not yet been created.
 */
#[AsEventListener(
    identifier: 'deferSysFileReferenceRecordOperation',
    event: RecordOperationSetupEvent::class,
    before: 'relationSortingAsMetaData'
)]
class DeferSysFileReference extends AbstractDetermineDeferredRecordOperation
{
    protected function getDependentRemoteId(): ?string
    {
        if (
            $this->getEvent()->getRecordOperation()->getTable() === 'sys_file_reference'
            && isset($this->getEvent()->getRecordOperation()->getDataForDataHandler()['uid_local'])
        ) {
            return $this->getEvent()->getRecordOperation()->getDataForDataHandler()['uid_local'];
        }

        return null;
    }
}
