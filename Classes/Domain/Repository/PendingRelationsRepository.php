<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Domain\Repository;

use Doctrine\DBAL\Result;
use FriendsOfTYPO3\Interest\Domain\Repository\Exception\InvalidQueryResultException;
use TYPO3\CMS\Core\Database\Connection;

/**
 * Database operations relating to pending relations to remote IDs that do not yet exist in the database.
 */
class PendingRelationsRepository extends AbstractRepository
{
    public const TABLE_NAME = 'tx_interest_pending_relations';

    /**
     * Get all pending.
     *
     * @param string $remoteId
     * @return array
     * @throws InvalidQueryResultException
     */
    public function get(string $remoteId): array
    {
        $queryBuilder = $this->getQueryBuilder();

        $result = $queryBuilder
            ->select('*')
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

        return $result->fetchAllAssociative();
    }

    /**
     * @param int $limit
     * @return list<array<string, mixed>>
     */
    public function findAll(int $limit): array
    {
        return $this
            ->getQueryBuilder()
            ->select('*')
            ->from(self::TABLE_NAME)
            ->orderBy('remote_id')
            ->addOrderBy('record_uid')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * Sets the relations for $field in record $uid in $table. Removes any existing records.
     *
     * @param string $table
     * @param string $field
     * @param int $uid
     * @param array $remoteIds
     * @param int $workspaceId
     */
    public function set(string $table, string $field, int $uid, array $remoteIds, int $workspaceId = 0): void
    {
        $this->removeLocal($table, $field, $uid, $workspaceId);

        // @phpstan-ignore empty.notAllowed
        $remoteIds = array_filter($remoteIds, fn(string $remoteId) => empty($remoteId) === false);

        foreach ($remoteIds as $remoteId) {
            $this->setSingle($table, $field, $uid, $remoteId, $workspaceId);
        }
    }

    /**
     * Sets a relation for $field in record $uid in $table. Does NOT remove any existing records.
     *
     * @param string $table
     * @param string $field
     * @param int $uid
     * @param string $remoteId
     * @param int $workspaceId
     */
    public function setSingle(
        string $table,
        string $field,
        int $uid,
        string $remoteId,
        int $workspaceId = 0
    ): void {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->insert(self::TABLE_NAME)
            ->values([
                'remote_id' => $remoteId,
                'table' => $table,
                'field' => $field,
                'record_uid' => $uid,
                'workspace' => $workspaceId,
            ])
            ->executeStatement();
    }

    /**
     * Removes all existing pending relations for $field in record $uid in $table.
     *
     * @param string $table
     * @param string|null $field If null, all pending relations for this UID will be removed.
     * @param int $uid
     * @param int|null $workspaceId If null, pending relations in all workspaces will be removed.
     */
    public function removeLocal(string $table, ?string $field, int $uid, ?int $workspaceId = null): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'table',
                    $queryBuilder->createNamedParameter($table)
                ),
                $queryBuilder->expr()->eq(
                    'record_uid',
                    $queryBuilder->createNamedParameter($uid)
                )
            );

        if ($field !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq(
                    'field',
                    $queryBuilder->createNamedParameter($field)
                )
            );
        }

        if ($workspaceId !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('workspace', $workspaceId));
        }

        $queryBuilder->executeStatement();
    }

    /**
     * Removes a single pending relation from $field in record $uid in $table to $remoteId.
     *
     * @param string $table
     * @param string $field
     * @param int $uid
     * @param string $remoteId
     * @param int $workspaceId
     */
    public function removeSingle(
        string $table,
        string $field,
        int $uid,
        string $remoteId,
        int $workspaceId = 0
    ): void {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'table',
                    $queryBuilder->createNamedParameter($table)
                ),
                $queryBuilder->expr()->eq(
                    'field',
                    $queryBuilder->createNamedParameter($field)
                ),
                $queryBuilder->expr()->eq(
                    'record_uid',
                    $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($remoteId)
                ),
                $queryBuilder->expr()->eq('workspace', $workspaceId)
            )
            ->executeStatement();
    }

    /**
     * Removes all existing pending relations for $remoteId in a workspace.
     *
     * @param string $remoteId
     * @param int $workspaceId
     */
    public function removeRemote(string $remoteId, int $workspaceId = 0): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'remote_id',
                    $queryBuilder->createNamedParameter($remoteId)
                ),
                $queryBuilder->expr()->eq('workspace', $workspaceId)
            )
            ->executeStatement();
    }

    /**
     * Moves the pending relations of a published draft to the live workspace. They replace pending relations from the
     * same fields.
     *
     * @param string $table
     * @param int $uid
     * @param int $workspaceId
     */
    public function publish(string $table, int $uid, int $workspaceId): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $fields = $queryBuilder
            ->select('field')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('table', $queryBuilder->createNamedParameter($table)),
                $queryBuilder->expr()->eq('record_uid', $uid),
                $queryBuilder->expr()->eq('workspace', $workspaceId)
            )
            ->groupBy('field')
            ->executeQuery()
            ->fetchFirstColumn();

        if ($fields === []) {
            return;
        }

        foreach ($fields as $field) {
            $this->removeLocal($table, $field, $uid, 0);
        }

        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->update(self::TABLE_NAME)
            ->set('workspace', 0)
            ->where(
                $queryBuilder->expr()->eq('table', $queryBuilder->createNamedParameter($table)),
                $queryBuilder->expr()->eq('record_uid', $uid),
                $queryBuilder->expr()->eq('workspace', $workspaceId)
            )
            ->executeStatement();
    }
}
