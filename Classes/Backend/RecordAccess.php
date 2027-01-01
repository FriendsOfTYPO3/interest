<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Backend;

use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Finds out what the current backend user can see.
 */
class RecordAccess
{
    public function canReadTable(string $table): bool
    {
        return TcaUtility::getSchema($table) !== null && $this->getBackendUser()->check('tables_select', $table);
    }

    /**
     * @param string $table
     * @param array<string, mixed> $row
     * @return bool
     */
    public function canReadRecord(string $table, array $row): bool
    {
        if ($this->getBackendUser()->isAdmin()) {
            return true;
        }

        if (!$this->canReadTable($table)) {
            return false;
        }

        return BackendUtility::readPageAccess(
            (int)($table === 'pages' ? $row['uid'] : $row['pid']),
            $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW)
        ) !== false;
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
