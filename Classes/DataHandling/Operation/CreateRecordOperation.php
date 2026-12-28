<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\IdentityConflictException;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\WorkspaceUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Handle a record creation operation.
 */
class CreateRecordOperation extends AbstractConstructiveRecordOperation
{
    public function __construct(
        RecordRepresentation $recordRepresentation,
        ?array $metaData = []
    ) {
        $identifier = $recordRepresentation->getRecordInstanceIdentifier();
        $remoteId = $identifier->getRemoteIdWithAspects();

        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        // A record deleted in the workspace can be created again. See RestoreRecordDeletedInWorkspace.
        if (
            $mappingRepository->exists($remoteId)
            && !WorkspaceUtility::isDeleted(
                $identifier->getTable(),
                $mappingRepository->get($remoteId),
                $identifier->getWorkspaceId()
            )
        ) {
            if (!$mappingRepository->exists($remoteId, $identifier->getWorkspaceId())) {
                throw new IdentityConflictException(
                    'The remote ID "' . $remoteId . '" already exists, but only as a draft in another workspace.',
                    1798387207
                );
            }

            throw new IdentityConflictException(
                'The remote ID "' . $remoteId . '" already exists.',
                1635780292790
            );
        }

        parent::__construct($recordRepresentation, $metaData);

        $uid = $this->getUid();

        if ($uid === 0) {
            $uid = $this->getUidPlaceholder();
        }

        $table = $recordRepresentation->getRecordInstanceIdentifier()->getTable();

        $this->dataHandler->datamap[$table][$uid] = $this->getDataForDataHandler();
    }
}
