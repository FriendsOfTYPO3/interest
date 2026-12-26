<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Create the translation fields if the table is translatable, language is set and nonzero, and the language field
 * hasn't already been set.
 */
#[AsEventListener(
    identifier: 'insertTranslationFields',
    event: RecordOperationSetupEvent::class,
    before: 'resolveStoragePid'
)]
class InsertTranslationFields implements RecordOperationEventHandlerInterface
{
    /**
     * @inheritDoc
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        $recordOperation = $event->getRecordOperation();

        if (
            // @extensionScannerIgnoreLine
            !$recordOperation->getLanguage() instanceof SiteLanguage
            || (
                // @extensionScannerIgnoreLine
                $recordOperation->getLanguage() instanceof SiteLanguage
                // @extensionScannerIgnoreLine
                && $recordOperation->getLanguage()->getLanguageId() === 0
            )
            || !TcaUtility::isLocalizable($recordOperation->getTable())
            || $recordOperation->isDataFieldSet(TcaUtility::getLanguageField($recordOperation->getTable()))
        ) {
            return;
        }

        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        $baseLanguageRemoteId = $mappingRepository->removeAspectsFromRemoteId($recordOperation->getRemoteId());

        $recordOperation->setDataFieldForDataHandler(
            TcaUtility::getLanguageField($recordOperation->getTable()),
            // @extensionScannerIgnoreLine
            $recordOperation->getLanguage()->getLanguageId()
        );

        $transOrigPointerField = TcaUtility::getTransOrigPointerField($recordOperation->getTable());

        if (
            ($transOrigPointerField ?? '') !== ''
            && !$recordOperation->isDataFieldSet($transOrigPointerField)
        ) {
            $recordOperation->setDataFieldForDataHandler($transOrigPointerField, $baseLanguageRemoteId);
        }

        $translationSourceField = TcaUtility::getTranslationSourceField($recordOperation->getTable());

        if (
            ($translationSourceField ?? '') !== ''
            && !$recordOperation->isDataFieldSet($translationSourceField)
        ) {
            $recordOperation->setDataFieldForDataHandler($translationSourceField, $baseLanguageRemoteId);
        }
    }
}
