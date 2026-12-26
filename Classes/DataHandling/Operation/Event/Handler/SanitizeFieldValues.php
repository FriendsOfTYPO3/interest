<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Ensures that fields only have allowed data types. Relations are arrays of remote IDs, other fields are float, int,
 * or string.
 * Fields with null values are unset.
 */
#[AsEventListener(
    identifier: 'sanitizeFieldValues',
    event: RecordOperationSetupEvent::class,
    before: 'deferIfPidDoesNotYetExist'
)]
class SanitizeFieldValues implements RecordOperationEventHandlerInterface
{
    protected AbstractRecordOperation $recordOperation;

    /**
     * @inheritDoc
     * @throws InvalidArgumentException
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        $this->recordOperation = $event->getRecordOperation();

        if ($this->recordOperation instanceof DeleteRecordOperation) {
            return;
        }

        foreach ($this->recordOperation->getDataForDataHandler() as $fieldName => $fieldValue) {
            if ($this->isRelationalField($fieldName)) {
                $sanitizedFieldValue = $this->sanitizeRelationValue($fieldValue);

                if ($sanitizedFieldValue !== $fieldValue) {
                    $this->recordOperation->setDataFieldForDataHandler($fieldName, $sanitizedFieldValue);
                }

                continue;
            }

            if (is_float($fieldValue) || is_int($fieldValue) || is_string($fieldValue)) {
                continue;
            }

            throw new InvalidArgumentException(
                'Unsupported value type "' . get_debug_type($fieldValue) . '" in the field "' . $fieldName . '".',
                1695198635
            );
        }
    }

    /**
     * Returns the remote IDs in a relation field as an array. Remote IDs that are numbers, e.g. from JSON, are
     * converted to strings.
     *
     * @param mixed $fieldValue A comma-separated list or an array of remote IDs.
     * @return array
     */
    protected function sanitizeRelationValue(mixed $fieldValue): array
    {
        if (is_int($fieldValue) || is_float($fieldValue)) {
            $fieldValue = (string)$fieldValue;
        }

        if (!is_array($fieldValue)) {
            return GeneralUtility::trimExplode(',', $fieldValue, true);
        }

        return array_map(
            fn(mixed $remoteId): mixed => is_int($remoteId) || is_float($remoteId) ? (string)$remoteId : $remoteId,
            $fieldValue
        );
    }

    /**
     * Specifies if field must be processed as relational or not.
     *
     * @param string $field
     * @return bool
     * @internal
     */
    public function isRelationalField(string $field): bool
    {
        $settings = $this->recordOperation->getSettings();

        if (
            isset($settings['relationOverrides.'][$this->recordOperation->getTable() . '.'][$field])
            || isset($settings['relationOverrides.'][$this->recordOperation->getTable() . '.'][$field . '.'])
        ) {
            return (bool)$this->recordOperation->getContentObjectRenderer()->stdWrap(
                $settings['relationOverrides.'][$this->recordOperation->getTable() . '.'][$field] ?? '',
                $settings['relationOverrides.'][$this->recordOperation->getTable() . '.'][$field . '.'] ?? []
            );
        }

        return TcaUtility::isRelationalField(
            $this->recordOperation->getTable(),
            $field,
            $this->recordOperation->getDataForDataHandler(),
            $this->recordOperation->getRemoteId()
        );
    }
}
