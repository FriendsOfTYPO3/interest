<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception;

/**
 * Thrown if the record operation has been stored, and will be executed when another record has been created.
 */
class DeferredRecordOperationException extends StopRecordOperationException
{
    public function __construct(string $message, int $code, private readonly string $dependentRemoteId)
    {
        parent::__construct($message, $code);
    }

    /**
     * Returns the remote ID the operation is waiting for.
     *
     * @return string
     */
    public function getDependentRemoteId(): string
    {
        return $this->dependentRemoteId;
    }
}
