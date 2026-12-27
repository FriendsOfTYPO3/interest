<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Saves metadata information about sorting order for all MM-relation fields with >1 items. This information is used
 * when persisting the foreign side of the relation to ensure the ordering is correct, even if the foreign relations are
 * created one-by-one.
 *
 * @see FixSortingPositionsOnRemoteRelationRecords
 */
#[AsEventListener(
    identifier: 'relationSortingAsMetaData',
    event: RecordOperationSetupEvent::class,
    before: 'validateFieldNames'
)]
class RelationSortingAsMetaData implements RecordOperationEventHandlerInterface
{
    /**
     * @var AbstractRecordOperationEvent
     */
    protected AbstractRecordOperationEvent $event;

    /**
     * @inheritDoc
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if ($event->getRecordOperation() instanceof DeleteRecordOperation) {
            return;
        }

        $this->event = $event;

        $mmFieldConfigurations = $this->getSortedMmRelationFieldConfigurations();

        if (count($mmFieldConfigurations) === 0) {
            return;
        }

        $this->addSortingIntentToMetaData($mmFieldConfigurations);
    }

    /**
     * Returns the TCA configurations (with overrides) for the table's MM fields.
     *
     * @return array
     * @internal
     */
    public function getSortedMmRelationFieldConfigurations(): array
    {
        $recordOperation = $this->getEvent()->getRecordOperation();

        if (!isset($GLOBALS['TCA'][$recordOperation->getTable()]['columns'])) {
            return [];
        }

        $fieldConfigurations = [];
        foreach (array_keys($GLOBALS['TCA'][$recordOperation->getTable()]['columns']) as $fieldName) {
            $fieldConfiguration = $this->getTcaFieldConfigurationAndRespectColumnsOverrides(
                $recordOperation,
                $fieldName
            );

            if (
                ($fieldConfiguration['MM'] ?? '') !== ''
                && (!isset($fieldConfiguration['maxitems']) || $fieldConfiguration['maxitems'] > 1)
            ) {
                $fieldConfigurations[$fieldName] = $fieldConfiguration;
            }
        }

        return $fieldConfigurations;
    }

    /**
     * Persists the sorting intent (ordered remoteIds) to meta data.
     *
     * @param array $fieldConfigurations
     * @internal
     */
    public function addSortingIntentToMetaData(array $fieldConfigurations): void
    {
        $recordOperation = $this->getEvent()->getRecordOperation();

        $sortingIntents = [];
        foreach (array_keys($fieldConfigurations) as $fieldName) {
            $sortingIntent = $recordOperation->getDataForDataHandler()[$fieldName] ?? [];

            if ($sortingIntent === []) {
                continue;
            }

            if (!is_array($sortingIntent)) {
                $sortingIntent = explode(',', (string)$sortingIntent);
            }

            $sortingIntents[$fieldName] = $sortingIntent;
        }

        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        $mappingRepository->setMetaDataValue(
            $recordOperation->getRemoteId(),
            self::getMetaDataKey($recordOperation->getWorkspaceId()),
            $sortingIntents
        );
    }

    /**
     * Returns the meta data key for the sorting intent in a workspace.
     *
     * @param int $workspaceId
     * @return string
     */
    public static function getMetaDataKey(int $workspaceId): string
    {
        return self::class . ($workspaceId === 0 ? '' : '|||W' . $workspaceId);
    }

    /**
     * @return AbstractRecordOperationEvent
     */
    public function getEvent(): AbstractRecordOperationEvent
    {
        return $this->event;
    }

    /**
     * Wrapper for TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(). Mockable in testing.
     *
     * @param AbstractRecordOperation $recordOperation
     * @param string $field
     * @return array
     * @internal
     */
    public function getTcaFieldConfigurationAndRespectColumnsOverrides(
        AbstractRecordOperation $recordOperation,
        string $field
    ): array {
        return TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides(
            $recordOperation->getTable(),
            $field,
            $recordOperation->getDataForDataHandler(),
            $recordOperation->getRemoteId()
        );
    }
}
