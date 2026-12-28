<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Utility;

use FriendsOfTYPO3\Interest\DataHandling\DataHandler;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Convenience functions related to relations.
 */
class RelationUtility
{
    /**
     * Adds a resolved pending relation to the DataHandler's datamap. The relation is added to the relations the field
     * already has. These are read the same way DataHandler reads them, from the field value, an MM table, or a
     * foreign_field relation.
     *
     * @param DataHandler $dataHandler
     * @param array $pendingRelation Row from the pending relations table.
     * @param string $foreignTable Table of the record the relation points to.
     * @param string|int $foreignUid UID, or placeholder for a new record, of the record the relation points to.
     */
    public static function addResolvedPendingRelationToDataHandler(
        DataHandler $dataHandler,
        array $pendingRelation,
        string $foreignTable,
        $foreignUid
    ): void {
        $table = $pendingRelation['table'];
        $field = $pendingRelation['field'];
        $uid = (int)$pendingRelation['record_uid'];

        $row = WorkspaceUtility::getRecord($table, $uid);

        // If there is no longer a draft, it has been discarded together with its relations.
        if (
            $row === null
            || (isset($row['t3ver_wsid']) && (int)$row['t3ver_wsid'] !== (int)($pendingRelation['workspace'] ?? 0))
        ) {
            return;
        }

        $fieldConfiguration = TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides($table, $field, $row);

        $relationHandler = self::getRelationHandlerForField($table, $uid, $field, $row, $fieldConfiguration);

        $prependTableName = TcaUtility::hasRelationToMultipleTables($table, $field);

        $relations = $relationHandler->getValueArray($prependTableName);

        $relations[] = ($prependTableName ? $foreignTable . '_' : '') . $foreignUid;

        $dataHandler->datamap[$table][$uid][$field] = implode(',', array_unique($relations));
    }

    /**
     * Returns a RelationHandler with the existing relations in a field.
     *
     * @param string $table
     * @param int $uid UID of the live record.
     * @param string $field
     * @param array $row The record. The draft, if there is one in the current workspace.
     * @param array $fieldConfiguration
     * @return RelationHandler
     */
    protected static function getRelationHandlerForField(
        string $table,
        int $uid,
        string $field,
        array $row,
        array $fieldConfiguration
    ): RelationHandler {
        $allowedTables = ($fieldConfiguration['type'] ?? '') === 'group'
            ? ($fieldConfiguration['allowed'] ?? '')
            : ($fieldConfiguration['foreign_table'] ?? '');

        /** @var RelationHandler $relationHandler */
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);

        $relationHandler->start(
            (string)($row[$field] ?? ''),
            (string)$allowedTables,
            (string)($fieldConfiguration['MM'] ?? ''),
            // Drafts have their own MM relations, but other records relate to the live record.
            ($fieldConfiguration['MM'] ?? '') === '' ? $uid : (int)$row['uid'],
            $table,
            $fieldConfiguration
        );

        return $relationHandler;
    }

    /**
     * Returns the relations from a record field.
     *
     * @param string $table The table name
     * @param int $uid The record UID
     * @param string $field The field name
     * @param array $rowWithRecordType Real or simulated record data. Must at least contain type value.
     * @return array
     */
    public static function getRelationsFromField(
        string $table,
        int $uid,
        string $field,
        array $rowWithRecordType = []
    ): array {
        return self::getRelationsFromFieldConfiguration(
            $table,
            $uid,
            TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(
                $table,
                $field,
                $rowWithRecordType
            )
        );
    }

    /**
     * Returns the relations from a record field based on the field configuration.
     *
     * @param string $table
     * @param int $uid
     * @param array $fieldConfig
     * @return array
     */
    public static function getRelationsFromFieldConfiguration(
        string $table,
        int $uid,
        array $fieldConfig
    ): array {
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);

        $relationHandler->start(
            '',
            $fieldConfig['foreign_table'],
            '',
            $uid,
            $table,
            $fieldConfig
        );

        return $relationHandler->tableArray;
    }

    /**
     * Update the relation count for inline (IRRE) and file fields in parent records to this record.
     *
     * @see UpdateCountOnForeignSideOfInlineRecord
     *
     * @param string $localTable
     * @param int $localUid The child record. It can be soft-deleted.
     */
    public static function updateParentRecordInlineFieldRelationCount(string $localTable, int $localUid): void
    {
        $inlineRelations = TcaUtility::getInlineRelationsToTable($localTable);

        if (count($inlineRelations) === 0) {
            return;
        }

        $childRecord = DatabaseUtility::getRecordIncludingDeleted($localTable, $localUid);

        if ($childRecord === null) {
            return;
        }

        foreach ($inlineRelations as $foreignTable => $fields) {
            $typeField = TcaUtility::getTypeFieldForTable($foreignTable);

            foreach ($fields as $foreignFieldName => $recordTypes) {
                foreach ($recordTypes as $recordType) {
                    $fieldConfiguration = TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(
                        $foreignTable,
                        $foreignFieldName,
                        $typeField === null ? [] : [$typeField => $recordType]
                    );

                    if (!self::isChildRecordInField($childRecord, $foreignTable, $fieldConfiguration)) {
                        continue;
                    }

                    self::updateRelationCount(
                        $foreignTable,
                        (int)$childRecord[$fieldConfiguration['foreign_field']],
                        $foreignFieldName,
                        $localTable,
                        $fieldConfiguration
                    );

                    // The relations are the same for the other record types.
                    break;
                }
            }
        }
    }

    /**
     * Update the relation count in a single field of a parent record.
     *
     * @param string $parentTable
     * @param int $parentUid
     * @param string $parentField
     * @param string $childTable
     * @param array $fieldConfiguration TCA configuration of the field in the parent table.
     */
    protected static function updateRelationCount(
        string $parentTable,
        int $parentUid,
        string $parentField,
        string $childTable,
        array $fieldConfiguration
    ): void {
        $workspaceId = WorkspaceUtility::getCurrentWorkspaceId();

        $parentRecord = WorkspaceUtility::getRecord($parentTable, $parentUid);

        // Don't change the live record from a workspace.
        if ($parentRecord === null || (int)($parentRecord['t3ver_wsid'] ?? 0) !== $workspaceId) {
            return;
        }

        $relations = self::getRelationsFromFieldConfiguration($parentTable, $parentUid, $fieldConfiguration);

        $visibleRelations = array_filter(
            $relations[$childTable] ?? [],
            static fn($uid): bool => WorkspaceUtility::isVisible($childTable, (int)$uid, $workspaceId)
        );

        $queryBuilder = DatabaseUtility::getQueryBuilderForTable($parentTable);

        $queryBuilder
            ->update($parentTable)
            ->set($parentField, count($visibleRelations))
            ->where($queryBuilder->expr()->eq('uid', (int)$parentRecord['uid']))
            ->executeStatement();
    }

    /**
     * Returns true if a record is a child record in an inline or file field.
     *
     * @param array $childRecord
     * @param string $parentTable
     * @param array $fieldConfiguration TCA configuration of the field in the parent table.
     * @return bool
     */
    protected static function isChildRecordInField(
        array $childRecord,
        string $parentTable,
        array $fieldConfiguration
    ): bool {
        if ((int)($childRecord[$fieldConfiguration['foreign_field'] ?? ''] ?? 0) === 0) {
            return false;
        }

        $matchFields = $fieldConfiguration['foreign_match_fields'] ?? [];

        if (($fieldConfiguration['foreign_table_field'] ?? '') !== '') {
            $matchFields[$fieldConfiguration['foreign_table_field']] = $parentTable;
        }

        foreach ($matchFields as $matchField => $value) {
            if ((string)($childRecord[$matchField] ?? '') !== (string)$value) {
                return false;
            }
        }

        return true;
    }

    /**
     * Transform single-value array into scalar value to prevent Data Handler error.
     *
     * @param string $table
     * @param string $field
     * @param array $value
     * @return string
     */
    public static function reduceArrayToScalar(string $table, string $field, array $value): string
    {
        if (
            $value === []
            && (
                $field === TcaUtility::getTranslationSourceField($table)
                || $field === TcaUtility::getTransOrigPointerField($table)
            )
        ) {
            return '0';
        }

        return implode(',', $value);
    }
}
