<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Domain\Repository;

use Doctrine\DBAL\Result;
use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\IdentityConflictException;
use FriendsOfTYPO3\Interest\Domain\Repository\Exception\InvalidQueryResultException;
use FriendsOfTYPO3\Interest\Utility\DatabaseUtility;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use FriendsOfTYPO3\Interest\Utility\WorkspaceUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Repository for interaction with the database table tx_interest_remote_id_mapping.
 */
class RemoteIdMappingRepository extends AbstractRepository
{
    public const TABLE_NAME = 'tx_interest_remote_id_mapping';

    public const LANGUAGE_ASPECT_PREFIX = '|||L';

    /**
     * @var array Cache of remoteId (key) to localId (value) mapping
     */
    protected static array $remoteToLocalIdCache = [];

    /**
     * @var array Cache of remoteId (key) to table (value) mapping
     */
    protected static array $remoteIdToTableCache = [];

    /**
     * @var array Meta data entries (value) for remote IDs (key) that have not yet been mapped to a UID.
     */
    protected static array $unmappedMetaDataEntries = [];

    /**
     * Clears the cached mappings, so they are read from the database again.
     */
    public static function clearCache(): void
    {
        self::$remoteToLocalIdCache = [];
        self::$remoteIdToTableCache = [];
        self::$unmappedMetaDataEntries = [];
    }

    /**
     * Get the local ID equivalent for $remoteId.
     *
     * @param string $remoteId
     * @return int Local ID. Zero if it doesn't exist.
     * @throws InvalidQueryResultException
     */
    public function get(string $remoteId, ?AbstractRecordOperation $recordOperation = null): int
    {
        $remoteId = $this->addAspectsToRemoteId($remoteId, $recordOperation);

        if (isset(self::$remoteToLocalIdCache[$remoteId])) {
            return (int)self::$remoteToLocalIdCache[$remoteId];
        }

        $queryBuilder = $this->getQueryBuilder();

        $result = $queryBuilder
            ->select('uid_local', 'table')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($remoteId, Connection::PARAM_STR)
                )
            )
            ->executeQuery();

        if (!($result instanceof Result)) {
            throw new InvalidQueryResultException(
                'Query result was not an instance of ' . Result::class,
                1648879827875
            );
        }

        $row = $result->fetchAssociative();

        self::$remoteToLocalIdCache[$remoteId] = $row === false ? 0 : (int)$row['uid_local'];
        self::$remoteIdToTableCache[$remoteId] = $row === false ? null : $row['table'];

        if (
            self::$remoteToLocalIdCache[$remoteId] > 0
            && DatabaseUtility::getRecord($row['table'], self::$remoteToLocalIdCache[$remoteId]) === null
        ) {
            $this->remove($remoteId);
        }

        return self::$remoteToLocalIdCache[$remoteId];
    }

    /**
     * Returns the table the remote ID is related to, or null if there is no such relation.
     *
     * @param string $remoteId
     * @return string|null
     */
    public function table(string $remoteId, ?AbstractRecordOperation $recordOperation = null): ?string
    {
        $remoteId = $this->addAspectsToRemoteId($remoteId, $recordOperation);

        if (isset(self::$remoteIdToTableCache[$remoteId])) {
            return self::$remoteIdToTableCache[$remoteId];
        }

        $this->get($remoteId);

        return self::$remoteIdToTableCache[$remoteId] !== '' ? self::$remoteIdToTableCache[$remoteId] : null;
    }

    /**
     * @param string $remoteId
     * @param string $tableName
     * @param int $uid
     * @param AbstractRecordOperation|null $recordOperation Must be set when called from within a record operation
     * @throws IdentityConflictException
     */
    public function add(
        string $remoteId,
        string $tableName,
        int $uid,
        ?AbstractRecordOperation $recordOperation = null
    ): void {
        $remoteId = $this->addAspectsToRemoteId($remoteId, $recordOperation);

        if ($this->exists($remoteId)) {
            throw new IdentityConflictException(
                'The remote ID "' . $remoteId . '" is already mapped.',
                1616582391
            );
        }

        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->insert(self::TABLE_NAME)
            ->values([
                'remote_id' => $remoteId,
                'table' => $tableName,
                'uid_local' => $uid,
                // The hash is only used in the live workspace.
                'record_hash' => $recordOperation instanceof AbstractRecordOperation
                    && $recordOperation->getWorkspaceId() === 0
                    ? $recordOperation->getHash()
                    : '',
                'crdate' => time(),
                'tstamp' => time(),
                'touched' => time(),
                'metadata' => json_encode(self::$unmappedMetaDataEntries[$remoteId] ?? []),
            ])
            ->executeStatement();

        self::$remoteToLocalIdCache[$remoteId] = $uid;
        self::$remoteIdToTableCache[$remoteId] = $tableName;
    }

    /**
     * Update the `touched` property timestamp. This timestamp indicates when a $remoteId's record changed or would have
     * changed if the hash wasn't the same.
     *
     * @param string $remoteId
     */
    public function touch(string $remoteId): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->update(self::TABLE_NAME)
            ->set('touched', time())
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($remoteId)
                )
            )
            ->executeStatement();
    }

    /**
     * Returns the timestamp when the remote ID was last touched or zero if it hasn't been touched or doesn't exist.
     *
     * @param string $remoteId
     * @return int timestamp
     */
    public function touched(string $remoteId): int
    {
        $queryBuilder = $this->getQueryBuilder();

        return (int)$queryBuilder
            ->select('touched')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($remoteId)
                )
            )
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * Returns remote IDs that have not been touched since $timestamp.
     *
     * @param int $timestamp
     * @param bool $excludeManual Exclude manual entries. Since they are managed in the backend they are usually never
     *                            touched.
     * @return string[] Remote IDs
     */
    public function findAllUntouchedSince(int $timestamp, bool $excludeManual = true): array
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder->where($queryBuilder->expr()->lt('touched', $timestamp));

        if ($excludeManual) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('manual', 0));
        }

        return $queryBuilder
            ->select('remote_id')
            ->from(self::TABLE_NAME)
            ->executeQuery()
            ->fetchFirstColumn();
    }

    /**
     * @return string[] All tables that have records with a remote ID.
     */
    public function findTables(): array
    {
        return $this
            ->getQueryBuilder()
            ->select('table')
            ->from(self::TABLE_NAME)
            ->groupBy('table')
            ->orderBy('table')
            ->executeQuery()
            ->fetchFirstColumn();
    }

    /**
     * Returns the mappings touched most recently.
     *
     * @param string $searchTerm A part of the remote ID.
     * @param string[] $tables
     * @param int $limit
     * @return list<array<string, mixed>>
     */
    public function search(string $searchTerm, array $tables, int $limit): array
    {
        if ($tables === []) {
            return [];
        }

        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder->where(
            $queryBuilder->expr()->in(
                'table',
                $queryBuilder->createNamedParameter($tables, Connection::PARAM_STR_ARRAY)
            )
        );

        if ($searchTerm !== '') {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->like(
                    'remote_id',
                    $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards($searchTerm) . '%')
                )
            );
        }

        return $queryBuilder
            ->select('remote_id', 'table', 'uid_local', 'touched', 'manual')
            ->from(self::TABLE_NAME)
            ->orderBy('touched', 'DESC')
            ->addOrderBy('uid', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * Returns the tables of remote IDs that have not been touched since $timestamp.
     *
     * @param int $timestamp
     * @param string[] $tables Only include these tables. All tables if empty.
     * @param bool $excludeManual Exclude manual entries. Since they are managed in the backend they are usually never
     *                            touched.
     * @return array<int|string, string> Tables, with remote IDs as keys.
     */
    public function findTablesUntouchedSince(int $timestamp, array $tables = [], bool $excludeManual = true): array
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder->where($queryBuilder->expr()->lt('touched', $timestamp));

        if ($tables !== []) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->in(
                    'table',
                    $queryBuilder->createNamedParameter($tables, Connection::PARAM_STR_ARRAY)
                )
            );
        }

        if ($excludeManual) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('manual', 0));
        }

        return $queryBuilder
            ->select('remote_id', 'table')
            ->from(self::TABLE_NAME)
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllKeyValue();
    }

    /**
     * Returns remote IDs that have been touched since $timestamp, including at $timestamp.
     *
     * @param int $timestamp
     * @param bool $excludeManual Exclude manual entries. Since they are managed in the backend they are usually never
     *                            touched.
     * @return string[] Remote IDs
     */
    public function findAllTouchedSince(int $timestamp, bool $excludeManual = true): array
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder->where($queryBuilder->expr()->gte('touched', $timestamp));

        if ($excludeManual) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('manual', 0));
        }

        return $queryBuilder
            ->select('remote_id')
            ->from(self::TABLE_NAME)
            ->executeQuery()
            ->fetchFirstColumn();
    }

    /**
     * Checks if a relation to a local ID exists for remoteId.
     *
     * @param string $remoteId
     * @param int|null $workspaceId If set, only returns true if the record is visible in this workspace.
     * @return bool
     */
    public function exists(string $remoteId, ?int $workspaceId = null): bool
    {
        $uid = $this->get($remoteId);

        if ($uid === 0 || $workspaceId === null) {
            return $uid !== 0;
        }

        return WorkspaceUtility::isVisible((string)$this->table($remoteId), $uid, $workspaceId);
    }

    /**
     * Remove an mapping from the table.
     *
     * @param string $remoteId
     */
    public function remove(string $remoteId, ?AbstractRecordOperation $recordOperation = null): void
    {
        $remoteId = $this->addAspectsToRemoteId($remoteId, $recordOperation);

        self::$remoteToLocalIdCache[$remoteId] = 0;
        self::$remoteIdToTableCache[$remoteId] = '';

        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($remoteId)
                )
            )
            ->executeStatement();
    }

    /**
     * Getting mapped remoteId.
     *
     * @param string $table
     * @param int $uid Must be base language UID (language UID equals zero).
     * @return string|bool
     * @throws InvalidQueryResultException
     */
    public function getRemoteId(string $table, int $uid)
    {
        $queryBuilder = $this->getQueryBuilder();

        $result = $queryBuilder
            ->select('remote_id')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->and(
                    $queryBuilder->expr()->eq(
                        'table',
                        $queryBuilder->createNamedParameter($table)
                    ),
                    $queryBuilder->expr()->eq(
                        'uid_local',
                        $queryBuilder->createNamedParameter($uid)
                    )
                )
            )
            ->executeQuery();

        if (!($result instanceof Result)) {
            throw new InvalidQueryResultException(
                'Query result was not an instance of ' . Result::class,
                1648881689774
            );
        }

        return $result->fetchOne();
    }

    /**
     * Updates the status hash of a remote ID so we can optimize and avoid duplicate updates.
     *
     * @param AbstractRecordOperation $recordOperation
     */
    public function update(AbstractRecordOperation $recordOperation): void
    {
        $queryBuilder = $this->getQueryBuilder();

        // The hash represents the data in the live record.
        if ($recordOperation->getWorkspaceId() === 0) {
            $queryBuilder->set('record_hash', $recordOperation->getHash());
        }

        $queryBuilder
            ->update(self::TABLE_NAME)
            ->set('tstamp', time())
            ->set('touched', time())
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($recordOperation->getRemoteId())
                )
            )
            ->executeStatement();
    }

    /**
     * Clears the hash of a remote ID, so the next operation is executed even if it is the same as the previous one.
     *
     * @param string $remoteId
     */
    public function clearHash(string $remoteId): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->update(self::TABLE_NAME)
            ->set('record_hash', '')
            ->where($queryBuilder->expr()->eq('remote_id', $queryBuilder->createNamedParameter($remoteId)))
            ->executeStatement();
    }

    /**
     * Returns true if the $recordOperation is the same as last time we updated this remote ID. Always returns false in
     * workspaces, as drafts can be published or discarded at any time.
     *
     * @param AbstractRecordOperation $recordOperation
     * @return bool
     * @throws InvalidQueryResultException
     */
    public function isSameAsPrevious(AbstractRecordOperation $recordOperation): bool
    {
        if (!$this->exists($recordOperation->getRemoteId())) {
            return false;
        }

        if (!Context::isDryRun()) {
            $this->touch($recordOperation->getRemoteId());
        }

        if ($recordOperation->getWorkspaceId() !== 0) {
            return false;
        }

        $queryBuilder = $this->getQueryBuilder();

        $result = $queryBuilder
            ->count('remote_id')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($recordOperation->getRemoteId())
                ),
                $queryBuilder->expr()->eq(
                    'record_hash',
                    $queryBuilder->createNamedParameter($recordOperation->getHash())
                )
            )
            ->executeQuery();

        if (!($result instanceof Result)) {
            throw new InvalidQueryResultException(
                'Query result was not an instance of ' . Result::class,
                1648881720215
            );
        }

        return (bool)$result->fetchOne();
    }

    /**
     * Returns data from the `metadata` field, used to hold internal data used for data retrieval optimization etc.
     *
     * @param string $remoteId
     * @return array
     * @throws InvalidQueryResultException
     */
    public function getMetaData(string $remoteId): array
    {
        $queryBuilder = $this->getQueryBuilder();

        $result = $queryBuilder
            ->select('metadata')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($remoteId, Connection::PARAM_STR)
                )
            )
            ->executeQuery();

        if (!($result instanceof Result)) {
            throw new InvalidQueryResultException(
                'Query result was not an instance of ' . Result::class,
                1648879655137
            );
        }

        $metaData = $result->fetchOne();

        if ($metaData === false) {
            return [];
        }

        $metaData = json_decode((string)$metaData, true) ?? [];

        if (!is_array($metaData)) {
            return [];
        }

        return $metaData;
    }

    /**
     * Retrieve a meta data value from the `metadata` field, used to hold internal data used for data retrieval
     * optimization etc.
     *
     * @param string $remoteId
     * @param string $key
     * @return string|float|int|array|null Null if value wasn't found
     */
    public function getMetaDataValue(string $remoteId, string $key)
    {
        return $this->getMetaData($remoteId)[$key] ?? null;
    }

    /**
     * Set a meta data value used to hold internal data used for data retrieval optimization etc.
     *
     * @param string $remoteId
     * @param string $key
     * @param string|float|int|array|null $value
     */
    public function setMetaDataValue(string $remoteId, string $key, $value): void
    {
        $recordExists = $this->exists($remoteId);

        $metaData = $recordExists ? $this->getMetaData($remoteId) : self::$unmappedMetaDataEntries[$remoteId] ?? [];

        $metaData[$key] = $value;

        if (!$recordExists) {
            self::$unmappedMetaDataEntries[$remoteId] = $metaData;

            return;
        }

        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->update(self::TABLE_NAME)
            ->set('metadata', json_encode($metaData))
            ->set('tstamp', time())
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($remoteId)
                )
            )
            ->executeStatement();
    }

    /**
     * Adds aspects, such as language and workspace ID to a remote ID based on the $recordOperation. If the
     * $recordOperation is null, language null or language ID zero  , the $remoteId is removed unchanged.
     *
     * @param string $remoteId
     * @param AbstractRecordOperation|null $recordOperation
     * @return string
     */
    public function addAspectsToRemoteId(string $remoteId, ?AbstractRecordOperation $recordOperation): string
    {
        if (
            !$recordOperation instanceof AbstractRecordOperation
            || !TcaUtility::isLocalizable($recordOperation->getTable())
            // @extensionScannerIgnoreLine
            || !$recordOperation->getLanguage() instanceof SiteLanguage
            // @extensionScannerIgnoreLine
            || $recordOperation->getLanguage()->getLanguageId() === 0
        ) {
            return $remoteId;
        }

        // @extensionScannerIgnoreLine
        $languageAspect = self::LANGUAGE_ASPECT_PREFIX . $recordOperation->getLanguage()->getLanguageId();

        if (str_contains($remoteId, $languageAspect)) {
            return $remoteId;
        }

        $remoteId = $this->removeAspectsFromRemoteId($remoteId);

        return $remoteId . $languageAspect;
    }

    /**
     * @param string $remoteId
     * @return string
     */
    public function removeAspectsFromRemoteId(string $remoteId): string
    {
        if (!str_contains($remoteId, self::LANGUAGE_ASPECT_PREFIX)) {
            return $remoteId;
        }

        return substr($remoteId, 0, strpos($remoteId, self::LANGUAGE_ASPECT_PREFIX));
    }
}
