<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Domain\Repository;

/**
 * The database log.
 */
class LogRepository extends AbstractRepository
{
    public const TABLE_NAME = 'tx_interest_log';

    /**
     * Returns the most recent requests where at least one operation failed.
     *
     * @param int $limit
     * @return list<array<string, mixed>>
     */
    public function findErrors(int $limit): array
    {
        $queryBuilder = $this->getQueryBuilder();

        return $queryBuilder
            ->select('timestamp', 'method', 'uri', 'status_code', 'response_body')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('status_code', 207),
                    $queryBuilder->expr()->gte('status_code', 400)
                )
            )
            ->orderBy('timestamp', 'DESC')
            ->addOrderBy('uid', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
