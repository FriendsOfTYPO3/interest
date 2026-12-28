<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Workspace;

use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\Utility\DatabaseUtility;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Finds the ID of the workspace in a request.
 */
class WorkspaceResolver
{
    public const LIVE_WORKSPACE = 'live';

    public const TABLE_NAME = 'sys_workspace';

    public const IDENTIFIER_FIELD = 'tx_interest_identifier';

    /**
     * Returns the ID of a workspace.
     *
     * @param string $workspace "live", a workspace ID, or a workspace's API identifier. Empty for the default.
     * @return int
     * @throws InvalidArgumentException if the workspace doesn't exist. There is no fallback to the live workspace, as
     *                                  drafts would be published.
     */
    public function resolve(string $workspace): int
    {
        $workspace = strtolower(trim($workspace));

        if ($workspace === '') {
            $workspace = GeneralUtility::makeInstance(ConfigurationProvider::class)->getDefaultWorkspace();

            if (self::isLiveWorkspace($workspace)) {
                return $this->findOnlyAccessibleWorkspaceId() ?? 0;
            }
        }

        if (self::isLiveWorkspace($workspace)) {
            return 0;
        }

        if (TcaUtility::getSchema(self::TABLE_NAME) === null) {
            throw new InvalidArgumentException(
                'The workspace "' . $workspace . '" can\'t be used. The extension "workspaces" is not installed.',
                1798387202
            );
        }

        $workspaceId = $this->findWorkspaceId($workspace);

        if ($workspaceId === null) {
            throw new InvalidArgumentException(
                'The workspace "' . $workspace . '" doesn\'t exist.',
                1798387203
            );
        }

        return $workspaceId;
    }

    /**
     * Returns true if the string refers to the live workspace, which doesn't have a record.
     *
     * @param string $workspace
     * @return bool
     */
    public static function isLiveWorkspace(string $workspace): bool
    {
        return $workspace === self::LIVE_WORKSPACE || (ctype_digit($workspace) && (int)$workspace === 0);
    }

    /**
     * Returns the ID of the only workspace the backend user can access. Returns null if the user has access to the live
     * workspace, no workspace, or multiple workspaces.
     *
     * @return int|null
     */
    protected function findOnlyAccessibleWorkspaceId(): ?int
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        if (
            TcaUtility::getSchema(self::TABLE_NAME) === null
            || !$backendUser instanceof BackendUserAuthentication
            || $backendUser->checkWorkspace(0) !== false
        ) {
            return null;
        }

        $workspaces = $this
            ->getQueryBuilder()
            ->select('*')
            ->from(self::TABLE_NAME)
            ->executeQuery()
            ->fetchAllAssociative();

        $accessibleWorkspaces = array_filter(
            $workspaces,
            static fn(array $workspace): bool => $backendUser->checkWorkspace($workspace) !== false
        );

        return count($accessibleWorkspaces) === 1 ? (int)current($accessibleWorkspaces)['uid'] : null;
    }

    /**
     * @param string $workspace A workspace ID or API identifier.
     * @return int|null
     */
    protected function findWorkspaceId(string $workspace): ?int
    {
        $queryBuilder = $this->getQueryBuilder();

        // API identifiers can't consist of digits only.
        $constraint = ctype_digit($workspace)
            ? $queryBuilder->expr()->eq('uid', (int)$workspace)
            : $queryBuilder->expr()->eq(self::IDENTIFIER_FIELD, $queryBuilder->createNamedParameter($workspace));

        $workspaceId = $queryBuilder
            ->select('uid')
            ->from(self::TABLE_NAME)
            ->where($constraint)
            ->executeQuery()
            ->fetchOne();

        return $workspaceId === false ? null : (int)$workspaceId;
    }

    protected function getQueryBuilder(): QueryBuilder
    {
        $queryBuilder = DatabaseUtility::getQueryBuilderForTable(self::TABLE_NAME);

        $queryBuilder
            ->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        return $queryBuilder;
    }
}
