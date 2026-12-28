<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Attempts to resolve the storage PID.
 */
#[AsEventListener(
    identifier: 'resolveStoragePid',
    event: RecordOperationSetupEvent::class,
    before: 'generateRecordOperationHash'
)]
class ResolveStoragePid implements RecordOperationEventHandlerInterface
{
    /**
     * @inheritDoc
     * @throws InvalidArgumentException
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if (
            !isset($event->getRecordOperation()->getDataForDataHandler()['pid'])
            && !($event->getRecordOperation() instanceof CreateRecordOperation)
        ) {
            return;
        }

        $rootLevelCapability = TcaUtility::getSchema($event->getRecordOperation()->getTable())
            ?->getCapability(TcaSchemaCapability::RestrictionRootLevel);

        if ($rootLevelCapability?->getRootLevelType() === 1) {
            $event->getRecordOperation()->setStoragePid(0);

            return;
        }

        if (isset($event->getRecordOperation()->getDataForDataHandler()['pid'])) {
            $event->getRecordOperation()->setStoragePid(
                GeneralUtility::makeInstance(RemoteIdMappingRepository::class)
                    ->get((string)$event->getRecordOperation()->getDataForDataHandler()['pid'])
            );

            return;
        }

        $settings = $event->getRecordOperation()->getSettings();

        $pid = $event->getRecordOperation()->getContentObjectRenderer()->stdWrap(
            $settings['persistence.']['storagePid'] ?? '',
            $settings['persistence.']['storagePid.'] ?? []
        );

        if ($pid === null || $pid === '') {
            $pid = 0;
        }

        if (!MathUtility::canBeInterpretedAsInteger($pid)) {
            throw new InvalidArgumentException(
                'The PID "' . $pid . '" is invalid and must be an integer.',
                1634213325242
            );
        }

        $event->getRecordOperation()->setStoragePid((int)$pid);
    }
}
