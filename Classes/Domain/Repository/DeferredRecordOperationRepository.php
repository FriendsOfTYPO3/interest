<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Domain\Repository;

use Doctrine\DBAL\Result;
use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\Exception\InvalidQueryResultException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

class DeferredRecordOperationRepository extends AbstractRepository
{
    public const TABLE_NAME = 'tx_interest_deferred_operation';

    /**
     * Add a record operation to the list of deferred operations.
     *
     * @param string $dependentRemoteId
     * @param AbstractRecordOperation $operation
     */
    public function add(string $dependentRemoteId, AbstractRecordOperation $operation): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->insert(self::TABLE_NAME)->values([
                'crdate' => time(),
                'dependent_remote_id' => $dependentRemoteId,
                'class' => $operation::class,
                'arguments' => serialize([$operation->getRecordRepresentation(), $operation->getMetaData()]),
            ])
            ->executeStatement();
    }

    /**
     * Get all deferred operations waiting for $dependentRemoteId.
     *
     * @throws InvalidQueryResultException
     */
    public function get(string $dependentRemoteId): array
    {
        $queryBuilder = $this->getQueryBuilder();

        $result = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'dependent_remote_id',
                    $queryBuilder->createNamedParameter($dependentRemoteId)
                )
            )
            ->orderBy('crdate')
            ->executeQuery();

        if (!($result instanceof Result)) {
            throw new InvalidQueryResultException(
                'Query result was not an instance of ' . Result::class,
                1649683955507
            );
        }

        $rows = $result->fetchAllAssociative();

        if ($rows === false) {
            return [];
        }

        return array_map($this->restoreRow(...), $rows);
    }

    /**
     * Returns deferred operations, starting with the oldest.
     *
     * @param int $limit
     * @param int|null $olderThan Only return operations deferred before this timestamp.
     * @param string|null $dependentRemoteId Only return operations waiting for this remote ID.
     * @return array[]
     */
    public function findAll(int $limit, ?int $olderThan = null, ?string $dependentRemoteId = null): array
    {
        $queryBuilder = $this->getQueryBuilder();

        $rows = $this
            ->addFilter($queryBuilder, $olderThan, $dependentRemoteId)
            ->select('*')
            ->from(self::TABLE_NAME)
            ->orderBy('crdate')
            ->addOrderBy('uid')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map($this->restoreRow(...), $rows);
    }

    /**
     * Returns the number of deferred operations. See findAll() for the parameters.
     */
    public function countAll(?int $olderThan = null, ?string $dependentRemoteId = null): int
    {
        $queryBuilder = $this->getQueryBuilder();

        return (int)$this
            ->addFilter($queryBuilder, $olderThan, $dependentRemoteId)
            ->count('*')
            ->from(self::TABLE_NAME)
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * Deletes deferred operations, so they will never be executed. See findAll() for the parameters.
     *
     * @return int The number of deleted operations.
     */
    public function deleteOlderThan(int $olderThan, ?string $dependentRemoteId = null): int
    {
        $queryBuilder = $this->getQueryBuilder();

        return $this
            ->addFilter($queryBuilder, $olderThan, $dependentRemoteId)
            ->delete(self::TABLE_NAME)
            ->executeStatement();
    }

    private function addFilter(
        QueryBuilder $queryBuilder,
        ?int $olderThan,
        ?string $dependentRemoteId
    ): QueryBuilder {
        if ($olderThan !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->lt(
                    'crdate',
                    $queryBuilder->createNamedParameter($olderThan, Connection::PARAM_INT)
                )
            );
        }

        if ($dependentRemoteId !== null) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq(
                    'dependent_remote_id',
                    $queryBuilder->createNamedParameter($dependentRemoteId)
                )
            );
        }

        return $queryBuilder;
    }

    /**
     * Adds a hash and restores the arguments, which are serialized in the database.
     *
     * @param array $row
     * @return array
     */
    private function restoreRow(array $row): array
    {
        $row['_hash'] = md5($row['dependent_remote_id'] . $row['class'] . $row['arguments']);

        $row['arguments'] = unserialize($row['arguments'], ['allowed_classes' => [
            RecordRepresentation::class,
            RecordInstanceIdentifier::class,
        ]]);

        return $row;
    }

    /**
     * Delete a specific deferred operation, identified by its unique identifier.
     *
     * @param int $uid
     */
    public function delete(int $uid): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'uid',
                    $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)
                )
            )
            ->executeStatement();
    }
}
