<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Workspace;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\ProcessDeferredRecordOperations;
use FriendsOfTYPO3\Interest\DataHandling\PendingRelationResolver;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\SingletonInterface;

/**
 * Resolves pending relations and executes deferred operations that have been waiting for a record to be published.
 */
class PublishedRecordProcessor implements SingletonInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var string[]
     */
    protected array $remoteIds = [];

    public function __construct(
        private readonly RemoteIdMappingRepository $mappingRepository,
        private readonly PendingRelationsRepository $pendingRelationsRepository,
        private readonly PendingRelationResolver $pendingRelationResolver,
        private readonly ProcessDeferredRecordOperations $processDeferredRecordOperations
    ) {
    }

    public function add(string $remoteId): void
    {
        $this->remoteIds[] = $remoteId;
    }

    /**
     * Processes the published records. Must be called after everything has been published, as records published later
     * might overwrite the relations.
     */
    public function process(): void
    {
        $remoteIds = array_unique($this->remoteIds);

        $this->remoteIds = [];

        foreach ($remoteIds as $remoteId) {
            // The record is gone if its deletion was published.
            if (!$this->mappingRepository->exists($remoteId)) {
                continue;
            }

            foreach ($this->pendingRelationsRepository->get($remoteId) as $pendingRelation) {
                $this->tryToExecute($remoteId, fn(): array => $this->pendingRelationResolver->resolve(
                    $pendingRelation,
                    (string)$this->mappingRepository->table($remoteId),
                    $this->mappingRepository->get($remoteId)
                ));
            }

            $this->tryToExecute($remoteId, function () use ($remoteId): array {
                $this->processDeferredRecordOperations->processDeferredOperations($remoteId);

                return [];
            });
        }
    }

    /**
     * Logs errors, as they must not prevent publishing. The editor might not have access to change the other records.
     * Relations that can't be resolved are kept, and can be resolved using the command interest:pendingrelations.
     *
     * @param string $remoteId
     * @param callable $callback Returns an array of error messages.
     */
    protected function tryToExecute(string $remoteId, callable $callback): void
    {
        try {
            $errors = $callback();
        } catch (\Throwable $exception) {
            $errors = [$exception->getMessage()];
        }

        if ($errors !== []) {
            $this->logger?->error(
                'Error when processing the published record with remote ID "{remoteId}": {errors}',
                ['remoteId' => $remoteId, 'errors' => implode(', ', $errors)]
            );
        }
    }
}
