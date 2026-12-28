<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AccessRestrictedException;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Utility\RelationUtility;
use FriendsOfTYPO3\Interest\Utility\WorkspaceUtility;
use FriendsOfTYPO3\Interest\Workspace\WorkspaceSwitcher;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Resolves pending relations to a record that already exists.
 */
class PendingRelationResolver
{
    /**
     * Adds the relation in the workspace of the pending relation. The pending relation is removed if successful.
     *
     * @param array $pendingRelation Row from the pending relations table.
     * @param string $foreignTable Table of the record the relation points to.
     * @param int $foreignUid UID of the record the relation points to.
     * @return string[] Error messages. Empty if successful.
     * @throws AccessRestrictedException if the backend user doesn't have access to the workspace.
     */
    public function resolve(array $pendingRelation, string $foreignTable, int $foreignUid): array
    {
        $workspaceId = (int)$pendingRelation['workspace'];

        if ($this->isDraftDiscarded($pendingRelation)) {
            $this->remove($pendingRelation);

            return [];
        }

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);

        WorkspaceSwitcher::executeInWorkspace(
            $workspaceId,
            static function () use ($dataHandler, $pendingRelation, $foreignTable, $foreignUid): void {
                $dataHandler->start([], []);

                RelationUtility::addResolvedPendingRelationToDataHandler(
                    $dataHandler,
                    $pendingRelation,
                    $foreignTable,
                    $foreignUid
                );

                $dataHandler->process_datamap();
            }
        );

        if ($dataHandler->errorLog !== []) {
            return $dataHandler->errorLog;
        }

        $this->remove($pendingRelation);

        return [];
    }

    /**
     * Returns true if the pending relation belongs to a draft that no longer exists.
     *
     * @param array $pendingRelation
     * @return bool
     */
    protected function isDraftDiscarded(array $pendingRelation): bool
    {
        $schemaFactory = GeneralUtility::makeInstance(TcaSchemaFactory::class);

        return (int)$pendingRelation['workspace'] !== 0
            && $schemaFactory->has($pendingRelation['table'])
            && $schemaFactory->get($pendingRelation['table'])->hasCapability(TcaSchemaCapability::Workspace)
            && WorkspaceUtility::getDraft(
                $pendingRelation['table'],
                (int)$pendingRelation['record_uid'],
                (int)$pendingRelation['workspace']
            ) === null;
    }

    /**
     * Removes only this relation. Other relations from the same field may still be pending.
     *
     * @param array $pendingRelation
     */
    protected function remove(array $pendingRelation): void
    {
        GeneralUtility::makeInstance(PendingRelationsRepository::class)->removeSingle(
            $pendingRelation['table'],
            $pendingRelation['field'],
            (int)$pendingRelation['record_uid'],
            $pendingRelation['remote_id'],
            (int)$pendingRelation['workspace']
        );
    }
}
