<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Result;

use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\DeferredRecordOperationException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\RepeatedRecordOperationException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\StopRecordOperationException;

/**
 * The result of a single record operation.
 */
final readonly class OperationResult
{
    /**
     * @param OperationStatus $status
     * @param int $uid The UID of the record. Zero if it doesn't exist.
     * @param string|null $waitingFor The remote ID a deferred operation is waiting for.
     * @param int|null $errorCode HTTP status code
     * @param string|null $errorMessage
     */
    private function __construct(
        public OperationStatus $status,
        public int $uid = 0,
        public ?string $waitingFor = null,
        public ?int $errorCode = null,
        public ?string $errorMessage = null
    ) {
    }

    /**
     * @param AbstractRecordOperation $operation An operation that has been executed.
     * @param int $uid
     * @return self
     */
    public static function fromOperation(AbstractRecordOperation $operation, int $uid): self
    {
        return match (true) {
            $operation instanceof CreateRecordOperation => new self(OperationStatus::Created, $uid),
            $operation instanceof DeleteRecordOperation => new self(OperationStatus::Deleted),
            default => new self(OperationStatus::Updated, $uid),
        };
    }

    public static function fromStopException(StopRecordOperationException $exception, int $uid): self
    {
        return match (true) {
            $exception instanceof DeferredRecordOperationException => new self(
                OperationStatus::Deferred,
                $uid,
                $exception->getDependentRemoteId()
            ),
            $exception instanceof RepeatedRecordOperationException => new self(OperationStatus::Unchanged, $uid),
            default => new self(OperationStatus::Skipped, $uid),
        };
    }

    public static function fromError(int $code, string $message): self
    {
        return new self(OperationStatus::Failed, errorCode: $code, errorMessage: $message);
    }

    public function isSuccess(): bool
    {
        return $this->status !== OperationStatus::Failed;
    }

    /**
     * Returns the properties used in responses.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'success' => $this->isSuccess(),
            'status' => $this->status->value,
        ];

        if (!$this->isSuccess()) {
            $data['code'] = $this->errorCode;
            $data['message'] = $this->errorMessage;
        }

        if ($this->uid > 0) {
            $data['uid'] = $this->uid;
        }

        if ($this->waitingFor !== null) {
            $data['waitingFor'] = $this->waitingFor;
        }

        return $data;
    }
}
