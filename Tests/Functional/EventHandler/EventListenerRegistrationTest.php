<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\EventHandler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Resource\Event\AfterFileDeletedEvent;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The event listeners depend on each other, and other extensions use their identifiers to position their own listeners.
 */
class EventListenerRegistrationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    public static function eventDataProvider(): array
    {
        return [
            'record operation setup' => [
                RecordOperationSetupEvent::class,
                [
                    'insertTranslationFields',
                    'resolveStoragePid',
                    'generateRecordOperationHash',
                    'stopIfRepeatingPreviousRecord',
                    'persistFileData',
                    'deferSysFileReferenceRecordOperation',
                    'relationSortingAsMetaData',
                    'validateFieldNames',
                    'setContentObjectRendererLanguage',
                    'applyFieldDataTransformations',
                    'sanitizeFieldValues',
                    'deferIfPidDoesNotYetExist',
                    'mapUidsAndExtractPendingRelations',
                    'removeFieldsWithNullValue',
                    'removeEmptyValuesFromRelationFieldArrays',
                    'convertRelationFieldArraysToCsv',
                    'setPid',
                ],
            ],
            'record operation invocation' => [
                RecordOperationInvocationEvent::class,
                [
                    'restoreRecordDeletedInWorkspace',
                    'registerValuesOfRelationFields',
                    'addResolvedPendingRelationsToDataHandler',
                    'processDatamap',
                    'processUpdatedForeignFieldValues',
                    'processCmdmap',
                    'setUid',
                    'mapNewUidToRemoteId',
                    'persistPendingRelationInformation',
                    'processDeferredRecordOperations',
                    'updateCountOnForeignSideOfInlineRecord',
                    'fixSortingPositionsOnRemoteRelationRecords',
                    'removePendingRelationsForCreatedRecord',
                    'removePendingRelationsForDeletedRecord',
                ],
            ],
            'file deletion' => [
                AfterFileDeletedEvent::class,
                ['deleteRemoteIdForDeletedFile'],
            ],
        ];
    }

    /**
     * @param class-string $eventClassName
     * @param string[] $expectedIdentifiers
     */
    #[Test]
    #[DataProvider('eventDataProvider')]
    public function eventListenersAreRegisteredInOrder(string $eventClassName, array $expectedIdentifiers): void
    {
        $eventListeners = array_filter(
            $this->get(ListenerProvider::class)->getAllListenerDefinitions()[$eventClassName] ?? [],
            static fn(array $eventListener): bool => str_starts_with(
                $eventListener['service'],
                'FriendsOfTYPO3\\Interest\\'
            )
        );

        self::assertSame($expectedIdentifiers, array_keys($eventListeners));
    }
}
