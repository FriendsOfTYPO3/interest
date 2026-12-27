<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AccessRestrictedException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\DataHandlerErrorException;
use FriendsOfTYPO3\Interest\DataHandling\PendingRelationResolver;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * If a record has been successfully created, we can remove the pending relations records that were pointing to it. They
 * were processed earlier, but we couldn't remove them until we knew the record had been successfully created.
 *
 * @see AddResolvedPendingRelationsToDataHandler
 */
#[AsEventListener(
    identifier: 'removePendingRelationsForCreatedRecord',
    event: RecordOperationInvocationEvent::class,
    before: 'removePendingRelationsForDeletedRecord'
)]
class RemovePendingRelationsForCreatedRecord implements RecordOperationEventHandlerInterface
{
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        $recordOperation = $event->getRecordOperation();

        if (!$recordOperation->isSuccessful() || !$recordOperation instanceof CreateRecordOperation) {
            return;
        }

        $repository = GeneralUtility::makeInstance(PendingRelationsRepository::class);

        $remoteId = $recordOperation->getRemoteId();

        $repository->removeRemote($remoteId, $recordOperation->getWorkspaceId());

        // A live record is also visible in the other workspaces. Drafts are not, so relations stay pending until the
        // record is published.
        if ($recordOperation->getWorkspaceId() === 0) {
            $this->resolveInOtherWorkspaces($recordOperation, $repository->get($remoteId));
        }
    }

    /**
     * @throws DataHandlerErrorException
     */
    protected function resolveInOtherWorkspaces(
        CreateRecordOperation $recordOperation,
        array $pendingRelations
    ): void {
        foreach ($pendingRelations as $pendingRelation) {
            try {
                $errors = GeneralUtility::makeInstance(PendingRelationResolver::class)->resolve(
                    $pendingRelation,
                    $recordOperation->getTable(),
                    $recordOperation->getUid()
                );
            } catch (AccessRestrictedException) {
                // The relation can be resolved later, using the command interest:pendingrelations.
                continue;
            }

            if ($errors !== []) {
                throw new DataHandlerErrorException(
                    'Error occurred when resolving a pending relation in the workspace with ID '
                    . $pendingRelation['workspace'] . ': ' . implode(', ', $errors),
                    1798387208
                );
            }
        }
    }
}
