<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Hook;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\DatabaseUtility;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use FriendsOfTYPO3\Interest\Workspace\PublishedRecordProcessor;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Ensure remote ID entry is deleted if the record for the remote ID is deleted.
 */
class ProcessCmdmap
{
    /**
     * @param string $command
     * @param string $table
     * @param $id
     * @param $value
     * @param DataHandler $dataHandler
     * @param $pasteUpdate
     * @param $pasteDatamap
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName
     */
    public function processCmdmap_postProcess(
        string $command,
        string $table,
        $id,
        $value,
        DataHandler $dataHandler,
        $pasteUpdate,
        $pasteDatamap
    ): void {
        if ($command === 'delete' && !$this->recordExists($table, $id)) {
            /** @var RemoteIdMappingRepository $mappingRepository */
            $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

            $remoteId = $mappingRepository->getRemoteId($table, $id);

            if ($remoteId !== false) {
                $mappingRepository->remove($remoteId);
            }
        }
    }

    /**
     * Called when all commands have been processed, including publishing.
     *
     * @param DataHandler $dataHandler
     */
    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        if ($dataHandler->isOuterMostInstance()) {
            GeneralUtility::makeInstance(PublishedRecordProcessor::class)->process();
        }
    }

    /**
     * Checks if a record exists, also returning false if a delete field is set.
     */
    public function recordExists(string $table, int $uid): bool
    {
        $row = DatabaseUtility::getRecord($table, $uid);

        $schema = TcaUtility::getSchema($table);

        if ($row === null || $schema?->hasCapability(TcaSchemaCapability::SoftDelete) !== true) {
            return false;
        }

        return $row[$schema->getCapability(TcaSchemaCapability::SoftDelete)->getFieldName()] !== 1;
    }
}
