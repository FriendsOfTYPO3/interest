<?php

declare(strict_types=1);

use FriendsOfTYPO3\Interest\Workspace\WorkspaceIdentifierEvaluation;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

if (ExtensionManagementUtility::isLoaded('workspaces')) {
    ExtensionManagementUtility::addTCAcolumns(
        'sys_workspace',
        [
            'tx_interest_identifier' => [
                'label' => 'LLL:EXT:interest/Resources/Private/Language/locallang_db.xlf:sys_workspace.tx_interest_identifier',
                'description' => 'LLL:EXT:interest/Resources/Private/Language/locallang_db.xlf:sys_workspace.tx_interest_identifier.description',
                'config' => [
                    'type' => 'input',
                    'size' => 20,
                    'max' => 64,
                    'eval' => 'trim,lower,alphanum_x,' . WorkspaceIdentifierEvaluation::class . ',unique',
                ],
            ],
        ]
    );

    ExtensionManagementUtility::addToAllTCAtypes('sys_workspace', 'tx_interest_identifier', '', 'after:title');
}
