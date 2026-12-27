<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Defers a record where the remote ID for a PID doesn't exist yet.
 */
#[AsEventListener(
    identifier: 'deferIfPidDoesNotYetExist',
    event: RecordOperationSetupEvent::class,
    before: 'mapUidsAndExtractPendingRelations'
)]
class DeferIfPidDoesNotYetExist extends AbstractDetermineDeferredRecordOperation
{
    protected function getDependentRemoteId(): ?string
    {
        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        $pid = $this->getEvent()->getRecordOperation()->getDataForDataHandler()['pid'][0] ?? null;

        $workspaceId = $this->getEvent()->getRecordOperation()->getWorkspaceId();

        if ($pid !== null && $mappingRepository->exists($pid, $workspaceId)) {
            return null;
        }

        return $pid;
    }
}
