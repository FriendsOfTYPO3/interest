<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Workspace;

use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Evaluates the API identifier of a workspace. "live" is reserved for the live workspace, and digits for workspace IDs.
 */
class WorkspaceIdentifierEvaluation
{
    /**
     * Called by DataHandler when saving the field.
     *
     * @param string $value
     * @param string $isIn
     * @param bool $set If set to false, the field is not saved.
     * @return string
     */
    public function evaluateFieldValue(string $value, string $isIn, bool &$set): string
    {
        if ($value !== WorkspaceResolver::LIVE_WORKSPACE && !ctype_digit($value)) {
            return $value;
        }

        $set = false;

        GeneralUtility::makeInstance(FlashMessageService::class)
            ->getMessageQueueByIdentifier()
            ->enqueue(
                GeneralUtility::makeInstance(
                    FlashMessage::class,
                    'The API identifier "' . $value . '" was not saved. It can\'t be "'
                    . WorkspaceResolver::LIVE_WORKSPACE . '" or consist of digits only.',
                    '',
                    ContextualFeedbackSeverity::ERROR,
                    true
                )
            );

        return $value;
    }
}
