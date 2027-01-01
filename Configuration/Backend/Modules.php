<?php

declare(strict_types=1);

use FriendsOfTYPO3\Interest\Controller\Backend\ErrorsController;
use FriendsOfTYPO3\Interest\Controller\Backend\RemoteIdsController;
use FriendsOfTYPO3\Interest\Controller\Backend\WaitingController;

return [
    'interest' => [
        'parent' => 'content',
        'position' => ['after' => 'content_status'],
        'access' => 'user',
        'workspaces' => '*',
        'path' => '/module/content/interest',
        'iconIdentifier' => 'ext-interest',
        'labels' => 'interest.module',
        'inheritNavigationComponentFromMainModule' => false,
        'appearance' => [
            'dependsOnSubmodules' => true,
        ],
    ],
    'interest_remote_ids' => [
        'parent' => 'interest',
        'access' => 'user',
        'workspaces' => '*',
        'path' => '/module/content/interest/remote-ids',
        'iconIdentifier' => 'ext-interest',
        'labels' => 'interest.module_remote_ids',
        'inheritNavigationComponentFromMainModule' => false,
        'routes' => [
            '_default' => ['target' => RemoteIdsController::class . '::handleRequest'],
        ],
    ],
    'interest_waiting' => [
        'parent' => 'interest',
        'position' => ['after' => 'interest_remote_ids'],
        'access' => 'user',
        'workspaces' => '*',
        'path' => '/module/content/interest/waiting',
        'iconIdentifier' => 'ext-interest',
        'labels' => 'interest.module_waiting',
        'inheritNavigationComponentFromMainModule' => false,
        'routes' => [
            '_default' => ['target' => WaitingController::class . '::handleRequest'],
        ],
    ],
    // The messages might contain information about records the user doesn't have access to.
    'interest_errors' => [
        'parent' => 'interest',
        'position' => ['after' => 'interest_waiting'],
        'access' => 'admin',
        'workspaces' => '*',
        'path' => '/module/content/interest/errors',
        'iconIdentifier' => 'ext-interest',
        'labels' => 'interest.module_errors',
        'inheritNavigationComponentFromMainModule' => false,
        'routes' => [
            '_default' => ['target' => ErrorsController::class . '::handleRequest'],
        ],
    ],
];
