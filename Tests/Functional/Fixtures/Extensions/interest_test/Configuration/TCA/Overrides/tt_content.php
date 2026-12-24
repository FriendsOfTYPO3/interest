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
    ]
);
