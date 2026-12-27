<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Workspace;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AccessRestrictedException;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Executes code in a workspace.
 */
class WorkspaceSwitcher
{
    /**
     * Switches the backend user to a workspace, executes $callback, and switches back. DataHandler uses the backend
     * user's workspace. The workspace stored in the backend user's record is not changed.
     *
     * @param int $workspaceId
     * @param callable $callback
     * @throws AccessRestrictedException if the backend user doesn't have access to the workspace.
     */
    public static function executeInWorkspace(int $workspaceId, callable $callback): void
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        if (!$backendUser instanceof BackendUserAuthentication || $backendUser->workspace === $workspaceId) {
            $callback();

            return;
        }

        $context = GeneralUtility::makeInstance(Context::class);

        $previousAspect = $context->getAspect('workspace');
        $previousWorkspaceId = $backendUser->workspace;
        $previousWorkspaceRecord = $backendUser->workspaceRec;
        $previousGroupData = $backendUser->groupData;
        $previousUserRecord = $backendUser->user;

        if (!$backendUser->setTemporaryWorkspace($workspaceId)) {
            throw new AccessRestrictedException(
                'The backend user doesn\'t have access to the '
                . ($workspaceId === 0 ? 'live workspace' : 'workspace with ID ' . $workspaceId)
                . '. Add a workspace the user can access to the request, or configure a default workspace.',
                1798387204
            );
        }

        $context->setAspect('workspace', new WorkspaceAspect($workspaceId));

        try {
            // The page tree entry points depend on the workspace. Set the user's workspace, as it would be stored
            // otherwise. Admins have access to all pages.
            if (!$backendUser->isAdmin()) {
                $backendUser->user['workspace_id'] = $workspaceId;
                $backendUser->fetchGroupData();
            }

            $callback();
        } finally {
            $backendUser->workspace = $previousWorkspaceId;
            $backendUser->workspaceRec = $previousWorkspaceRecord;
            $backendUser->groupData = $previousGroupData;
            $backendUser->user = $previousUserRecord;

            $context->setAspect('workspace', $previousAspect);
        }
    }
}
