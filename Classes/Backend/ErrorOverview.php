<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Backend;

use FriendsOfTYPO3\Interest\Domain\Repository\JobRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\LogRepository;

/**
 * Lists failed requests from the database log and the message queue.
 */
class ErrorOverview
{
    public function __construct(
        private readonly LogRepository $logRepository,
        private readonly JobRepository $jobRepository
    ) {
    }

    /**
     * Finds the most recent errors.
     *
     * @param int $limit
     * @return list<array{time: int, origin: string, statusCode: int, messages: string[]}>
     */
    public function find(int $limit): array
    {
        $errors = [];

        foreach ($this->logRepository->findErrors($limit) as $row) {
            $errors[] = [
                'time' => (int)$row['timestamp'],
                'origin' => $row['method'] . ' ' . $row['uri'],
                'statusCode' => (int)$row['status_code'],
                'messages' => $this->getMessages((string)$row['response_body']),
            ];
        }

        foreach ($this->jobRepository->findErrors($limit) as $row) {
            $errors[] = [
                'time' => (int)$row['finished'],
                'origin' => 'jobs/' . $row['identifier'],
                'statusCode' => (int)$row['status_code'],
                'messages' => $this->getMessages((string)$row['response']),
            ];
        }

        usort($errors, static fn(array $a, array $b): int => $b['time'] <=> $a['time']);

        return array_slice($errors, 0, $limit);
    }

    /**
     * @param string $responseBody
     * @return string[]
     */
    private function getMessages(string $responseBody): array
    {
        $response = json_decode($responseBody, true);

        if (!is_array($response)) {
            return [];
        }

        if (!is_array($response['statuses'] ?? null)) {
            return [(string)($response['message'] ?? '')];
        }

        $messages = [];

        foreach ($response['statuses'] as $table => $records) {
            foreach ($records as $remoteId => $languages) {
                foreach (array_merge(...array_map(array_values(...), array_values($languages))) as $status) {
                    if ($status['success'] === false) {
                        $messages[] = $table . '/' . $remoteId . ': ' . $status['message'];
                    }
                }
            }
        }

        return $messages;
    }
}
