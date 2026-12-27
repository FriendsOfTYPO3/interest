<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractConstructiveRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\BeforeRecordOperationEventException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AccessRestrictedException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\IdentityConflictException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\DeferredRecordOperationRepository;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsEventListener(
    identifier: 'processDeferredRecordOperations',
    event: RecordOperationInvocationEvent::class,
    before: 'updateCountOnForeignSideOfInlineRecord'
)]
class ProcessDeferredRecordOperations implements RecordOperationEventHandlerInterface
{
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if ($event->getRecordOperation() instanceof DeleteRecordOperation) {
            return;
        }

        $this->processDeferredOperations($event->getRecordOperation()->getRemoteId());
    }

    /**
     * Executes the operations that are waiting for a remote ID.
     *
     * @param string $remoteId
     * @throws IdentityConflictException
     * @internal
     */
    public function processDeferredOperations(string $remoteId): void
    {
        /** @var DeferredRecordOperationRepository $repository */
        $repository = GeneralUtility::makeInstance(DeferredRecordOperationRepository::class);

        $previousHash = '';

        foreach ($repository->get($remoteId) as $deferredRow) {
            $deferredRowClassParents = class_parents($deferredRow['class']);

            if (!is_array($deferredRowClassParents)) {
                $deferredRowClassParents = [];
            }

            if (!$this->workspaceExists($deferredRow['arguments'] ?? null)) {
                $repository->delete($deferredRow['uid']);

                continue;
            }

            if (
                $previousHash !== $deferredRow['_hash']
                && $deferredRow['class'] !== DeleteRecordOperation::class
                && !in_array(DeleteRecordOperation::class, $deferredRowClassParents, true)
            ) {
                $previousHash = $deferredRow['_hash'];

                try {
                    try {
                        $deferredOperation = $this->createRecordOperation(
                            $deferredRow['class'],
                            $deferredRow['arguments']
                        );
                    } catch (IdentityConflictException $exception) {
                        if (
                            $deferredRow['class'] === CreateRecordOperation::class
                            || in_array(CreateRecordOperation::class, $deferredRowClassParents, true)
                        ) {
                            $deferredOperation = $this->createRecordOperation(
                                UpdateRecordOperation::class,
                                $deferredRow['arguments']
                            );
                        } else {
                            throw $exception;
                        }
                    }

                    $deferredOperation();
                    // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                } catch (BeforeRecordOperationEventException) {
                    // Ignore stop exception when processing deferred operations.
                } catch (AccessRestrictedException) {
                    // The operation was requested by a user with access to another workspace. Keep it for later.
                    continue;
                }
            }

            $repository->delete($deferredRow['uid']);
        }
    }

    /**
     * Returns false if the operation can't be executed because its workspace has been removed.
     *
     * @param mixed $constructorArguments
     * @return bool
     */
    protected function workspaceExists(mixed $constructorArguments): bool
    {
        $recordRepresentation = is_array($constructorArguments) ? $constructorArguments[0] ?? null : null;

        if (!$recordRepresentation instanceof RecordRepresentation) {
            return true;
        }

        try {
            $recordRepresentation->getRecordInstanceIdentifier()->getWorkspaceId();
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    /**
     * Create a record operation of $className with $constructorArguments. This method is useful for testing, but also
     * ensures that $className is a subclass of AbstractConstructiveRecordOperation.
     *
     * @param string $className
     * @param array $constructorArguments
     * @return AbstractConstructiveRecordOperation
     *
     * @internal
     */
    public function createRecordOperation(
        string $className,
        array $constructorArguments
    ): AbstractConstructiveRecordOperation {
        return new $className(... $constructorArguments);
    }
}
