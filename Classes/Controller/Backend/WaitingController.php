<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Controller\Backend;

use FriendsOfTYPO3\Interest\Backend\WaitingOverview;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;

/**
 * Backend module showing operations and relations waiting for a record that doesn't exist.
 */
#[AsController]
class WaitingController
{
    /**
     * The maximum number of operations and relations to show.
     */
    private const LIMIT = 100;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly WaitingOverview $waitingOverview
    ) {
    }

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        $view->makeDocHeaderModuleMenu();

        return $view
            ->assignMultiple([
                'operations' => $this->waitingOverview->findOperations(self::LIMIT),
                'relations' => $this->waitingOverview->findRelations(self::LIMIT),
                'limit' => self::LIMIT,
            ])
            ->renderResponse('Backend/Waiting');
    }
}
