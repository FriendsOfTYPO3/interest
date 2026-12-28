<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\DataHandler;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\DataHandlerErrorException;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use FriendsOfTYPO3\Interest\Utility\WorkspaceUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Checks MM relations from a recently created record and makes sure the record has the correct order in the list of
 * items on the remote side.
 *
 * @see RelationSortingAsMetaData
 */
#[AsEventListener(
    identifier: 'fixSortingPositionsOnRemoteRelationRecords',
    event: RecordOperationInvocationEvent::class,
    before: 'removePendingRelationsForCreatedRecord'
)]
class FixSortingPositionsOnRemoteRelationRecords implements RecordOperationEventHandlerInterface
{
    protected ?RemoteIdMappingRepository $mappingRepository = null;

    protected AbstractRecordOperationEvent $event;

    /**
     * @param AbstractRecordOperationEvent $event
     * @throws DataHandlerErrorException
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if (
            $event->getRecordOperation() instanceof DeleteRecordOperation
            || !$event->getRecordOperation()->isSuccessful()
        ) {
            return;
        }

        $this->event = $event;

        $this->mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        $data = $this->generateSortingData();

        if (count($data) > 0) {
            $this->persistData($data);
        }
    }

    /**
     * Returns the names of fields with an MM relation table.
     *
     * @return array
     */
    protected function getMmFieldConfigurations(): array
    {
        $recordOperation = $this->event->getRecordOperation();

        $persistedRecordData = WorkspaceUtility::getRecord(
            $recordOperation->getTable(),
            $recordOperation->getUid()
        ) ?? $recordOperation->getDataForDataHandler();

        $schema = TcaUtility::getSchema($recordOperation->getTable());

        $fieldConfigurations = [];
        foreach ($schema?->getFields()->getNames() ?? [] as $fieldName) {
            $fieldConfiguration = TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(
                $recordOperation->getTable(),
                $fieldName,
                $persistedRecordData
            );

            if (($fieldConfiguration['MM'] ?? '') !== '') {
                $fieldConfigurations[$fieldName] = $fieldConfiguration;
            }
        }

        return $fieldConfigurations;
    }

    /**
     * Returns ordered relations for a single field in a record.
     *
     * A remote ID can only occur once in one record, and not in multiple fields in the same record. Therefore, this
     * method will only return an empty array (remote ID is not in a sorted field) or a single-leaf array:
     *
     * [
     *     table => [
     *         relationId => [
     *             fieldName => [ uid, ... ]
     *         ]
     *     ]
     * ]
     *
     * @param string $table The table of the record.
     * @param int $relationId The UID of the record.
     * @return array
     */
    protected function orderOnForeignSideOfRelation(string $table, int $relationId): array
    {
        $foreignRemoteId = $this->mappingRepository->getRemoteId($table, $relationId);

        if ($foreignRemoteId === false) {
            return [];
        }

        $localRemoteId = $this->event->getRecordOperation()->getRemoteId();

        $orderingIntents = $this->mappingRepository->getMetaDataValue(
            $foreignRemoteId,
            RelationSortingAsMetaData::getMetaDataKey($this->event->getRecordOperation()->getWorkspaceId())
        ) ?? $this->mappingRepository->getMetaDataValue(
            $foreignRemoteId,
            RelationSortingAsMetaData::getMetaDataKey(0)
        ) ?? [];

        $fieldOrderingIntent = $this->findOrderingIntentContainingRemoteId($orderingIntents, $localRemoteId);

        if ($fieldOrderingIntent === null) {
            return [];
        }

        [$fieldName, $orderingIntent] = $fieldOrderingIntent;

        $relationRecord = WorkspaceUtility::getRecord($table, $relationId);

        $fieldConfiguration = TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(
            $table,
            $fieldName,
            $relationRecord
        );

        /** @var RelationHandler $relationHandler */
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);

        $relationHandler->start(
            '',
            $fieldConfiguration['type'] === 'group'
                ? $fieldConfiguration['allowed']
                : $fieldConfiguration['foreign_table'],
            $fieldConfiguration['MM'] ?? '',
            // Drafts have their own MM relations.
            $relationRecord['uid'] ?? $relationId,
            $table,
            $fieldConfiguration
        );

        $relations = $relationHandler->getFromDB();

        $prefixTable = TcaUtility::hasRelationToMultipleTables($table, $fieldName);

        $flattenedRelations = $this->flattenRelations($relations, $prefixTable);

        $orderedUids = $this->convertOrderingIntentToOrderedUids($orderingIntent, $prefixTable);

        // Save some time by not updating relations that are already in the intended order.
        if (array_values(array_intersect($flattenedRelations, $orderedUids)) === $orderedUids) {
            return [];
        }

        // Relations that are not in the ordering intent keep their order after the ordered relations.
        $orderedRelations = array_merge(
            $orderedUids,
            array_values(array_diff($flattenedRelations, $orderedUids))
        );

        return [
            $table => [
                (string)$relationId => [
                    // Comma-separated, as DataHandler doesn't accept arrays for all field types, e.g. "category".
                    $fieldName => implode(',', $orderedRelations),
                ],
            ],
        ];
    }

    /**
     * Returns the field name and ordering intent of the field whose ordering intent contains the remote ID.
     *
     * @param array<string, string[]> $orderingIntents Ordering intents keyed by field name.
     * @param string $remoteId
     * @return array{0: string, 1: string[]}|null Field name and ordering intent, or null if no ordering intent
     *                                            contains the remote ID.
     */
    protected function findOrderingIntentContainingRemoteId(array $orderingIntents, string $remoteId): ?array
    {
        foreach ($orderingIntents as $fieldName => $orderingIntent) {
            if (in_array($remoteId, $orderingIntent, true)) {
                return [$fieldName, $orderingIntent];
            }
        }

        return null;
    }

    /**
     * @return array
     */
    protected function generateSortingData(): array
    {
        $data = [];

        foreach ($this->getMmFieldConfigurations() as $fieldName => $fieldConfiguration) {
            $relationIds = $this->event->getRecordOperation()->getDataForDataHandler()[$fieldName] ?? [];

            if ($relationIds === [] || $relationIds === '') {
                continue;
            }

            if (!is_array($relationIds)) {
                $relationIds = explode(',', (string)$relationIds);
            }

            $fieldForeignTable = $fieldConfiguration['foreign_table'] ?? null;
            if (
                $fieldConfiguration['type'] === 'group'
                && $fieldConfiguration['allowed'] !== '*'
                && !str_contains((string)$fieldConfiguration['allowed'], ',')
            ) {
                $fieldForeignTable = $fieldConfiguration['allowed'];
            }

            foreach ($relationIds as $relationId) {
                $foreignTable = $fieldForeignTable;

                // In fields relating to multiple tables, each relation is prefixed with its table, e.g. "pages_123".
                if ($fieldConfiguration['type'] === 'group' && $foreignTable === null) {
                    $parts = explode('_', (string)$relationId);
                    $relationId = array_pop($parts);
                    $foreignTable = implode('_', $parts);
                }

                ArrayUtility::mergeRecursiveWithOverrule(
                    $data,
                    $this->orderOnForeignSideOfRelation($foreignTable, (int)$relationId)
                );
            }
        }

        return $data;
    }

    /**
     * @param array $data
     * @throws DataHandlerErrorException
     */
    protected function persistData(array $data): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();

        if (count($dataHandler->errorLog) > 0) {
            throw new DataHandlerErrorException(
                'Error occurred during foreign-side relation ordering in remote ID based on relations'
                . ' from remote ID "' . $this->event->getRecordOperation()->getRemoteId() . '": '
                . implode(', ', $dataHandler->errorLog)
                . ' Datamap: ' . json_encode($dataHandler->datamap),
                1641480842077
            );
        }
    }

    /**
     * Provided a multidimensional relation array, this method returns a single-dimensional array of UIDs or combined
     * table_UID strings.
     *
     * @param array $relations as [tableName => [ relationRecord => [ ... ], ... ] ].
     * @param bool $prefixTable
     * @return int[]|string[]
     */
    protected function flattenRelations(array $relations, bool $prefixTable): array
    {
        $flattenedRelations = [];

        foreach ($relations as $relationTable => $relation) {
            if (!$prefixTable) {
                $flattenedRelations = array_column($relation, 'uid');

                break;
            }

            $flattenedRelations = array_map(
                fn(int $item) => $relationTable . '_' . $item,
                array_column($relation, 'uid')
            );
        }

        return $flattenedRelations;
    }

    /**
     * Converts a list of remote IDs to an array of UID integers or combines table_UID strings.
     *
     * @param array $orderingIntent
     * @param bool $prefixTable
     * @return array
     */
    protected function convertOrderingIntentToOrderedUids(array $orderingIntent, bool $prefixTable): array
    {
        $orderedUids = [];
        foreach ($orderingIntent as $remoteIdToOrder) {
            $uid = $this->mappingRepository->get($remoteIdToOrder);

            if ($uid === 0) {
                continue;
            }

            if (!$prefixTable) {
                $orderedUids[] = $uid;

                continue;
            }

            $orderedUids[] = $this->mappingRepository->table($remoteIdToOrder) . '_' . $uid;
        }

        return $orderedUids;
    }
}
