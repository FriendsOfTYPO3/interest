<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\DeferredRecordOperationException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface as EventHandlerInterface;
use FriendsOfTYPO3\Interest\Domain\Repository\DeferredRecordOperationRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Abstract for event handlers dealing with deferred persistence. I.e. where a record operation should not be executed
 * now because other data needs to appear first. All subclasses must throw a DeferRecordOperationException.
 */
abstract class AbstractDetermineDeferredRecordOperation implements EventHandlerInterface
{
    /**
     * @var AbstractRecordOperationEvent
     */
    protected $event;

    /**
     * Defers the operation if deferRecordOperation() returns true.
     *
     * @param AbstractRecordOperationEvent $event
     */
    final public function __invoke(AbstractRecordOperationEvent $event): void
    {
        // In a dry run, the missing remote ID is one of the pending relations.
        if ($event->getRecordOperation() instanceof DeleteRecordOperation || Context::isDryRun()) {
            return;
        }

        $this->event = $event;

        $this->deferRecordOperation($this->getDependentRemoteId());
    }

    /**
     * Returns true if the current record operation should be deferred.
     *
     * @return string|null
     */
    abstract protected function getDependentRemoteId(): ?string;

    /**
     * Stores the deferred record operation.
     *
     * @throws DeferredRecordOperationException
     */
    final protected function deferRecordOperation(?string $dependentRemoteId)
    {
        if ($dependentRemoteId === null) {
            return;
        }

        /** @var RemoteIdMappingRepository $mappingRepository */
        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        if ($mappingRepository->exists($dependentRemoteId, $this->getEvent()->getRecordOperation()->getWorkspaceId())) {
            return;
        }

        /** @var DeferredRecordOperationRepository $deferredOperationRepository */
        $deferredOperationRepository = GeneralUtility::makeInstance(DeferredRecordOperationRepository::class);

        $deferredOperationRepository->add($dependentRemoteId, $this->getEvent()->getRecordOperation());

        throw new DeferredRecordOperationException(
            'Deferred record operation on remote ID "' . $this->getEvent()->getRecordOperation()->getRemoteId()
            . '". ' . ' Waiting for remote ID "' . $dependentRemoteId . '".',
            1634553398351,
            $dependentRemoteId
        );
    }

    /**
     * @return AbstractRecordOperationEvent
     */
    public function getEvent()
    {
        return $this->event;
    }
}
