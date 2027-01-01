<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Result;

use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\Message\PendingRelationMessage;

/**
 * An operation that has been prepared, but not executed.
 */
final readonly class DryRunResult implements ResultInterface
{
    /**
     * @param string $operation
     * @param int $uid The UID of the record. Zero if it doesn't exist.
     * @param array<string, mixed> $data The data that would be sent to DataHandler.
     * @param array<string, string[]> $pendingRelations Remote IDs that don't exist, with field names as keys.
     */
    private function __construct(
        public string $operation,
        public int $uid,
        public array $data = [],
        public array $pendingRelations = []
    ) {
    }

    /**
     * @param AbstractRecordOperation $operation An operation that has been prepared.
     * @param int $uid
     * @return self
     */
    public static function fromOperation(AbstractRecordOperation $operation, int $uid): self
    {
        if ($operation instanceof DeleteRecordOperation) {
            return new self('delete', $uid);
        }

        $data = $operation->getDataForDataHandler();

        $pendingRelations = [];

        while (true) {
            $message = $operation->retrieveMessage(PendingRelationMessage::class);

            if (!$message instanceof PendingRelationMessage) {
                break;
            }

            $pendingRelations[$message->getField()] = $message->getRemoteIds();

            // Empty because none of the records exist.
            if (($data[$message->getField()] ?? '') === '') {
                unset($data[$message->getField()]);
            }
        }

        return new self(
            $operation instanceof CreateRecordOperation ? 'create' : 'update',
            $uid,
            $data,
            $pendingRelations
        );
    }

    public function isSuccess(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        $properties = ['success' => true, 'operation' => $this->operation];

        if ($this->uid > 0) {
            $properties['uid'] = $this->uid;
        }

        if ($this->operation !== 'delete') {
            // An empty array would be encoded as a list.
            $properties['data'] = (object)$this->data;
        }

        if ($this->pendingRelations !== []) {
            $properties['pendingRelations'] = $this->pendingRelations;
        }

        return $properties;
    }
}
