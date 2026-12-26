<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\InvalidArgumentException;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Sets the language in the ContentObjectRenderer's data array.
 */
#[AsEventListener(
    identifier: 'setContentObjectRendererLanguage',
    event: RecordOperationSetupEvent::class,
    before: 'applyFieldDataTransformations'
)]
class SetContentObjectRendererLanguage implements RecordOperationEventHandlerInterface
{
    /**
     * @inheritDoc
     * @throws InvalidArgumentException
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        // @extensionScannerIgnoreLine
        if (!$event->getRecordOperation()->getLanguage() instanceof SiteLanguage) {
            // @extensionScannerIgnoreLine
            $event->getRecordOperation()->getContentObjectRenderer()->data['language'] = null;
        } else {
            // @extensionScannerIgnoreLine
            $event->getRecordOperation()->getContentObjectRenderer()->data['language']
                = $event->getRecordOperation()->getLanguage()->getHreflang();
        }
    }
}
