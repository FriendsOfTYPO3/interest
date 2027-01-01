<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Controller\Backend;

use FriendsOfTYPO3\Interest\Backend\ErrorOverview;
use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;

/**
 * Backend module showing failed requests.
 */
#[AsController]
class ErrorsController
{
    /**
     * The maximum number of errors to show.
     */
    private const LIMIT = 100;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly ErrorOverview $errorOverview,
        private readonly ConfigurationProvider $configurationProvider
    ) {
    }

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        $view->makeDocHeaderModuleMenu();

        return $view
            ->assignMultiple([
                'errors' => $this->errorOverview->find(self::LIMIT),
                'isLoggingEnabled' => $this->configurationProvider->isDatabaseLoggingEnabled(),
                'limit' => self::LIMIT,
            ])
            ->renderResponse('Backend/Errors');
    }
}
