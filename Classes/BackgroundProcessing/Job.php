<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\BackgroundProcessing;

/**
 * A request that is processed in the background.
 */
final readonly class Job
{
    /**
     * @param string $identifier
     * @param int $backendUserId
     * @param JobStatus $status
     * @param array<string, mixed> $request
     * @param int $responseStatusCode HTTP status code. Zero if the job isn't finished.
     * @param array<string, mixed> $response The decoded JSON response. Empty if the job isn't finished.
     */
    public function __construct(
        public string $identifier,
        public int $backendUserId,
        public JobStatus $status,
        public array $request,
        public int $responseStatusCode,
        public array $response
    ) {
    }

    /**
     * @param array<string, mixed> $row Database row.
     * @return self
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (string)$row['identifier'],
            (int)$row['be_user'],
            JobStatus::from((string)$row['status']),
            json_decode($row['request'] ?? '[]', true),
            (int)$row['status_code'],
            json_decode($row['response'] ?? '[]', true)
        );
    }
}
