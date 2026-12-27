<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Utility;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * Finds the version of a record in a workspace.
 *
 * A workspace consists of the live records and its own drafts. Drafts in other workspaces are not visible in it.
 */
class WorkspaceUtility
{
    /**
     * Returns the ID of the workspace operations are currently executed in.
     *
     * @return int
     */
    public static function getCurrentWorkspaceId(): int
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication ? max(0, $backendUser->workspace) : 0;
    }

    /**
     * Returns the record as it is in the current workspace: the draft if there is one, otherwise the live record. The
     * UID is the UID of the draft.
     *
     * @param string $table
     * @param int $uid The UID of the live record, or a record that only exists in the workspace.
     * @return array|null
     */
    public static function getRecord(string $table, int $uid): ?array
    {
        return self::getDraft($table, $uid, self::getCurrentWorkspaceId()) ?? DatabaseUtility::getRecord($table, $uid);
    }

    /**
     * Returns the draft of a record, or null if there is none in the workspace.
     *
     * @param string $table
     * @param int $uid
     * @param int $workspaceId
     * @return array|null
     */
    public static function getDraft(string $table, int $uid, int $workspaceId): ?array
    {
        if ($workspaceId === 0) {
            return null;
        }

        $draft = BackendUtility::getWorkspaceVersionOfRecord($workspaceId, $table, $uid);

        return $draft === false ? null : $draft;
    }

    /**
     * Returns true if the record exists in the workspace: it is live or a draft in the workspace, and it is not marked
     * as deleted there.
     *
     * @param string $table
     * @param int $uid
     * @param int $workspaceId
     * @return bool
     */
    public static function isVisible(string $table, int $uid, int $workspaceId): bool
    {
        if (!ExtensionManagementUtility::isLoaded('workspaces')) {
            return true;
        }

        $draft = self::getDraft($table, $uid, $workspaceId);

        if ($draft !== null) {
            return !self::isDeletePlaceholder($draft);
        }

        $record = DatabaseUtility::getRecord($table, $uid);

        return $record !== null && (int)($record['t3ver_wsid'] ?? 0) === 0;
    }

    /**
     * Returns true if a live record is marked as deleted in the workspace.
     *
     * @param string $table
     * @param int $uid
     * @param int $workspaceId
     * @return bool
     */
    public static function isDeleted(string $table, int $uid, int $workspaceId): bool
    {
        $draft = self::getDraft($table, $uid, $workspaceId);

        return $draft !== null && self::isDeletePlaceholder($draft);
    }

    protected static function isDeletePlaceholder(array $draft): bool
    {
        return VersionState::tryFrom((int)($draft['t3ver_state'] ?? 0)) === VersionState::DELETE_PLACEHOLDER;
    }
}
