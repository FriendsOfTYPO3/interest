<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\DataHandler;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\DataHandlerErrorException;
use FriendsOfTYPO3\Interest\Utility\WorkspaceUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * If a live record is deleted in a workspace and created again, the deletion is discarded. The operation will create a
 * draft of the live record.
 */
#[AsEventListener(
    identifier: 'restoreRecordDeletedInWorkspace',
    event: RecordOperationInvocationEvent::class,
    before: 'registerValuesOfRelationFields'
)]
class RestoreRecordDeletedInWorkspace implements RecordOperationEventHandlerInterface
{
    /**
     * @throws DataHandlerErrorException
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        $recordOperation = $event->getRecordOperation();

        if (
            !$recordOperation instanceof CreateRecordOperation
            || $recordOperation->getUid() === 0
            || !WorkspaceUtility::isDeleted(
                $recordOperation->getTable(),
                $recordOperation->getUid(),
                $recordOperation->getWorkspaceId()
            )
        ) {
            return;
        }

        $placeholder = WorkspaceUtility::getRecord($recordOperation->getTable(), $recordOperation->getUid());

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);

        $dataHandler->start([], [$recordOperation->getTable() => [$placeholder['uid'] => ['discard' => true]]]);
        $dataHandler->process_cmdmap();

        if ($dataHandler->errorLog !== []) {
            throw new DataHandlerErrorException(
                'Error occurred when restoring a record deleted in the workspace: '
                . implode(', ', $dataHandler->errorLog),
                1798387206
            );
        }
    }
}
