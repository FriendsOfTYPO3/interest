<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'ext-interest' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:interest/Resources/Public/Icons/Extension.svg',
    ],
    'ext-interest-mapping' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:interest/Resources/Public/Icons/RemoteIdMapping.svg',
    ],
    'ext-interest-mapping-manual' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:interest/Resources/Public/Icons/ManualRemoteIdMapping.svg',
    ],
    'ext-interest-cud-reaction' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:interest/Resources/Public/Icons/CreateUpdateDeleteReaction.svg',
    ],
];
