<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Utility;

use FriendsOfTYPO3\Interest\DataHandling\DataHandler;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\UpdateCountOnForeignSideOfInlineRecordEventHandler;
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

        $row = DatabaseUtility::getRecord($table, $uid);

        if ($row === null) {
            return;
        }

        $fieldConfiguration = TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides($table, $field, $row);

        $allowedTables = ($fieldConfiguration['type'] ?? '') === 'group'
            ? ($fieldConfiguration['allowed'] ?? '')
            : ($fieldConfiguration['foreign_table'] ?? '');

        /** @var RelationHandler $relationHandler */
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);

        $relationHandler->start(
            (string)($row[$field] ?? ''),
            (string)$allowedTables,
            (string)($fieldConfiguration['MM'] ?? ''),
            $uid,
            $table,
            $fieldConfiguration
        );

        $prependTableName = TcaUtility::hasRelationToMultipleTables($table, $field);

        $relations = $relationHandler->getValueArray($prependTableName);

        $relations[] = ($prependTableName ? $foreignTable . '_' : '') . $foreignUid;

        $dataHandler->datamap[$table][$uid][$field] = implode(',', array_unique($relations));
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
     * Returns the UIDs of records that share the same parent. Including the record $localUid itself.
     *
     * @param string $localTable
     * @param int $localUid
     * @param string $foreignTable
     * @param string $foreignField
     * @param int|string|null $recordType
     * @return array[] One key and one value. Key is the foreign table record UID and value is an array of relations.
     */
    public static function getSiblingRelationsOfForeignParent(
        string $localTable,
        int $localUid,
        string $foreignTable,
        string $foreignField,
        $recordType = null
    ): array {
        $rowWithTypeField = [];

        $typeField = TcaUtility::getTypeFieldForTable($foreignTable);

        if ($typeField !== null || $recordType === null) {
            $rowWithTypeField = [$typeField => $recordType];
        }

        $parentTableFieldConfig = TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(
            $foreignTable,
            $foreignField,
            $rowWithTypeField
        );

        /** @var RelationHandler $relationHandler */
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);

        $relationHandler->start(
            $localUid,
            $localTable,
            $parentTableFieldConfig['MM'] ?? '',
            0,
            $foreignTable,
            $parentTableFieldConfig
        );

        $relationHandler->getFromDB();

        $result = $relationHandler->results[$localTable][$localUid];

        if ($result[$parentTableFieldConfig['foreign_table_field']] !== $foreignTable) {
            return [];
        }

        $relations = self::getRelationsFromFieldConfiguration(
            $foreignTable,
            $result[$parentTableFieldConfig['foreign_field']],
            $parentTableFieldConfig
        );

        if (!in_array($localUid, $relations[$localTable], true)) {
            return [];
        }

        return [$result[$parentTableFieldConfig['foreign_field']] => $relations];
    }

    /**
     * Update the relation count for inline (IRRE) fields in parent records to this record.
     *
     * @see UpdateCountOnForeignSideOfInlineRecordEventHandler
     *
     * @param string $localTable
     * @param int $localUid
     * @param int $countModifier Number to add or subtract from the count.
     */
    public static function updateParentRecordInlineFieldRelationCount(
        string $localTable,
        int $localUid,
        int $countModifier = 0
    ): void {
        $inlineRelations = TcaUtility::getInlineRelationsToTable($localTable);

        if (count($inlineRelations) === 0) {
            return;
        }

        foreach ($inlineRelations as $foreignTable => $fields) {
            foreach ($fields as $foreignFieldName => $recordTypes) {
                foreach ($recordTypes as $recordType) {
                    $result = self::getSiblingRelationsOfForeignParent(
                        $localTable,
                        $localUid,
                        $foreignTable,
                        $foreignFieldName,
                        $recordType
                    );

                    $foreignUid = array_key_first($result);
                    $relations = $result[$foreignUid];

                    if (count($relations) === 0) {
                        continue;
                    }

                    $count = array_reduce(
                        $relations,
                        fn(int $carry, array $records) => $carry + count($records),
                        0
                    );

                    $queryBuilder = DatabaseUtility::getQueryBuilderForTable($foreignTable);

                    $queryBuilder
                        ->update($foreignTable)
                        ->set($foreignFieldName, $count + $countModifier)
                        ->where(
                            $queryBuilder->expr()->eq(
                                'uid',
                                $foreignUid
                            )
                        )
                        ->executeStatement();
                }
            }
        }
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
