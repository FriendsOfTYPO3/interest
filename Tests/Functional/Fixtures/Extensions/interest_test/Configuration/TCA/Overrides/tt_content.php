<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

ExtensionManagementUtility::addTCAcolumns(
    'tt_content',
    [
        // A group field relating to more than one table. The TYPO3 Core has no such field in tt_content.
        'tx_interesttest_relations' => [
            'label' => 'Relations to multiple tables',
            'config' => [
                'type' => 'group',
                'allowed' => 'pages,tt_content',
                'maxitems' => 50,
            ],
        ],
        // An inline field with content elements as child records. The TYPO3 Core has no such field in tt_content.
        'tx_interesttest_children' => [
            'label' => 'Child records',
            'config' => [
                'type' => 'inline',
                'foreign_table' => 'tt_content',
                'foreign_field' => 'tx_interesttest_parent',
                'foreign_table_field' => 'tx_interesttest_parent_table',
            ],
        ],
        'tx_interesttest_parent' => [
            'label' => 'Parent record',
            'config' => [
                'type' => 'group',
                'allowed' => 'tt_content',
                'maxitems' => 1,
                'size' => 1,
            ],
        ],
        'tx_interesttest_parent_table' => [
            'label' => 'Table of the parent record',
            'config' => [
                'type' => 'input',
            ],
        ],
    ]
);
