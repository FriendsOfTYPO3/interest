<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Utility\RelationUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Adds all the pending relations to the DataHandler's datamap, so the relations are created together with the record
 * they point to.
 */
#[AsEventListener(
    identifier: 'addResolvedPendingRelationsToDataHandler',
    event: RecordOperationInvocationEvent::class,
    before: 'processDatamap'
)]
class AddResolvedPendingRelationsToDataHandler implements RecordOperationEventHandlerInterface
{
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if (!($event->getRecordOperation() instanceof CreateRecordOperation)) {
            return;
        }

        $repository = GeneralUtility::makeInstance(PendingRelationsRepository::class);

        // The UID might have been set already, e.g. for a file.
        $uid = $event->getRecordOperation()->getUid();

        foreach ($repository->get($event->getRecordOperation()->getRemoteId()) as $pendingRelation) {
            // Other workspaces need another DataHandler operation. See RemovePendingRelationsForCreatedRecord.
            if ((int)$pendingRelation['workspace'] !== $event->getRecordOperation()->getWorkspaceId()) {
                continue;
            }

            RelationUtility::addResolvedPendingRelationToDataHandler(
                $event->getRecordOperation()->getDataHandler(),
                $pendingRelation,
                $event->getRecordOperation()->getTable(),
                $uid > 0 ? $uid : $event->getRecordOperation()->getUidPlaceholder()
            );
        }
    }
}
