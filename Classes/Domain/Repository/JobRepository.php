<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Domain\Repository;

use FriendsOfTYPO3\Interest\BackgroundProcessing\Job;
use FriendsOfTYPO3\Interest\BackgroundProcessing\JobStatus;

/**
 * Requests that are processed in the background.
 */
class JobRepository extends AbstractRepository
{
    public const TABLE_NAME = 'tx_interest_job';

    /**
     * @param array<string, mixed> $request
     * @param int $backendUserId
     * @return string The identifier of the job.
     */
    public function add(array $request, int $backendUserId): string
    {
        $identifier = bin2hex(random_bytes(16));

        $this
            ->getQueryBuilder()
            ->insert(self::TABLE_NAME)
            ->values([
                'identifier' => $identifier,
                'be_user' => $backendUserId,
                'status' => JobStatus::Queued->value,
                'created' => time(),
                'request' => json_encode($request, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            ])
            ->executeStatement();

        return $identifier;
    }

    public function get(string $identifier): ?Job
    {
        $queryBuilder = $this->getQueryBuilder();

        $row = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where($queryBuilder->expr()->eq('identifier', $queryBuilder->createNamedParameter($identifier)))
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : Job::fromRow($row);
    }

    /**
     * Marks a job as running.
     *
     * @param string $identifier
     * @return bool False if the job doesn't exist or another process has already started it.
     */
    public function start(string $identifier): bool
    {
        $queryBuilder = $this->getQueryBuilder();

        return $queryBuilder
            ->update(self::TABLE_NAME)
            ->set('status', JobStatus::Running->value)
            ->where(
                $queryBuilder->expr()->eq('identifier', $queryBuilder->createNamedParameter($identifier)),
                $queryBuilder->expr()->eq('status', $queryBuilder->createNamedParameter(JobStatus::Queued->value))
            )
            ->executeStatement() === 1;
    }

    /**
     * Saves the response and removes the request, as it's no longer needed and might be large.
     *
     * @param string $identifier
     * @param int $statusCode HTTP status code
     * @param string $response JSON
     */
    public function finish(string $identifier, int $statusCode, string $response): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->update(self::TABLE_NAME)
            ->set('status', JobStatus::Finished->value)
            ->set('finished', time())
            ->set('request', null)
            ->set('status_code', $statusCode)
            ->set('response', $response)
            ->where($queryBuilder->expr()->eq('identifier', $queryBuilder->createNamedParameter($identifier)))
            ->executeStatement();
    }

    /**
     * Returns the most recently finished jobs where at least one operation failed.
     *
     * @param int $limit
     * @return list<array<string, mixed>>
     */
    public function findErrors(int $limit): array
    {
        $queryBuilder = $this->getQueryBuilder();

        return $queryBuilder
            ->select('identifier', 'finished', 'status_code', 'response')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('status_code', 207),
                    $queryBuilder->expr()->gte('status_code', 400)
                )
            )
            ->orderBy('finished', 'DESC')
            ->addOrderBy('uid', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param int $timestamp Delete jobs that finished before this time.
     */
    public function deleteFinishedBefore(int $timestamp): void
    {
        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->gt('finished', 0),
                $queryBuilder->expr()->lt('finished', $timestamp)
            )
            ->executeStatement();
    }
}
