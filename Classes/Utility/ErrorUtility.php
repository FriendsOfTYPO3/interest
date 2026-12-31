<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Utility;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ErrorUtility
{
    /**
     * Writes an unexpected error to the TYPO3 log and returns a message that can be shown to the API user. The message
     * only contains the error in Development context, as it might reveal internal information.
     *
     * @param \Throwable $throwable
     * @return string
     */
    public static function logUnexpectedError(\Throwable $throwable): string
    {
        GeneralUtility::makeInstance(LogManager::class)
            ->getLogger(self::class)
            ->error('Error when handling request: ' . $throwable->getMessage(), ['exception' => $throwable]);

        return Environment::getContext()->isDevelopment()
            ? 'An exception occurred: ' . $throwable->getMessage()
            : 'An unexpected error occurred. See the TYPO3 log for details.';
    }
}
