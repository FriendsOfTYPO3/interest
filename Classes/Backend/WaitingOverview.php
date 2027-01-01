<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Backend;

use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\DeferredRecordOperationRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Lists operations and relations waiting for a record that doesn't exist.
 */
class WaitingOverview
{
    public function __construct(
        private readonly DeferredRecordOperationRepository $deferredOperationRepository,
        private readonly PendingRelationsRepository $pendingRelationsRepository,
        private readonly RecordAccess $recordAccess
    ) {
    }

    /**
     * Finds the operations that have been waiting the longest.
     *
     * @param int $limit
     * @return list<array<string, mixed>>
     */
    public function findOperations(int $limit): array
    {
        $operations = [];

        foreach ($this->deferredOperationRepository->findAll($limit) as $row) {
            $recordRepresentation = is_array($row['arguments']) ? $row['arguments'][0] ?? null : null;

            if (!$recordRepresentation instanceof RecordRepresentation) {
                continue;
            }

            $identifier = $recordRepresentation->getRecordInstanceIdentifier();

            if ($this->recordAccess->canReadTable($identifier->getTable())) {
                $operations[] = [
                    'waitingFor' => $row['dependent_remote_id'],
                    'since' => (int)$row['crdate'],
                    'table' => $identifier->getTable(),
                    'remoteId' => $identifier->getRemoteId(),
                ];
            }
        }

        return $operations;
    }

    /**
     * @param int $limit
     * @return list<array<string, mixed>>
     */
    public function findRelations(int $limit): array
    {
        $relations = [];

        foreach ($this->pendingRelationsRepository->findAll($limit) as $relation) {
            $row = BackendUtility::getRecord($relation['table'], (int)$relation['record_uid']);

            if ($row !== null && $this->recordAccess->canReadRecord($relation['table'], $row)) {
                $relations[] = [
                    'waitingFor' => $relation['remote_id'],
                    'table' => $relation['table'],
                    'field' => $relation['field'],
                    'uid' => (int)$relation['record_uid'],
                    'title' => BackendUtility::getRecordTitle($relation['table'], $row),
                    'row' => $row,
                ];
            }
        }

        return $relations;
    }
}
