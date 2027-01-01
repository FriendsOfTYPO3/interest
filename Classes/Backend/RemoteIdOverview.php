<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Backend;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Lists remote IDs and the records they represent.
 */
class RemoteIdOverview
{
    public function __construct(
        private readonly RemoteIdMappingRepository $mappingRepository,
        private readonly RecordAccess $recordAccess
    ) {
    }

    /**
     * @return string[] Tables that have records with a remote ID and that the backend user can read.
     */
    public function getTables(): array
    {
        return array_values(
            array_filter($this->mappingRepository->findTables(), $this->recordAccess->canReadTable(...))
        );
    }

    /**
     * Finds the remote IDs mentioned most recently.
     *
     * @param string $searchTerm A part of the remote ID.
     * @param string $table All tables if empty.
     * @param int $limit
     * @return list<array<string, mixed>>
     */
    public function find(string $searchTerm, string $table, int $limit): array
    {
        $tables = $table === '' ? $this->getTables() : array_intersect($this->getTables(), [$table]);

        $mappings = [];

        foreach ($this->mappingRepository->search($searchTerm, $tables, $limit) as $mapping) {
            $row = BackendUtility::getRecordWSOL($mapping['table'], (int)$mapping['uid_local']);

            if ($row === null || !$this->recordAccess->canReadRecord($mapping['table'], $row)) {
                continue;
            }

            $mappings[] = [
                'remoteId' => explode(RemoteIdMappingRepository::LANGUAGE_ASPECT_PREFIX, $mapping['remote_id'])[0],
                'table' => $mapping['table'],
                'tableTitle' => $this->getTableTitle($mapping['table']),
                'uid' => (int)$mapping['uid_local'],
                'title' => BackendUtility::getRecordTitle($mapping['table'], $row),
                'row' => $row,
                'touched' => (int)$mapping['touched'],
                'isManual' => (int)$mapping['manual'] === 1,
            ];
        }

        return $mappings;
    }

    private function getTableTitle(string $table): string
    {
        return TcaUtility::getSchema($table)?->getTitle($GLOBALS['LANG']->sL(...)) ?? $table;
    }
}
