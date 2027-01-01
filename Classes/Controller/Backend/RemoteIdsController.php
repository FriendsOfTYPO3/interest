<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Controller\Backend;

use FriendsOfTYPO3\Interest\Backend\RemoteIdOverview;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;

/**
 * Backend module showing remote IDs and the records they represent.
 */
#[AsController]
class RemoteIdsController
{
    /**
     * The maximum number of remote IDs to show.
     */
    private const LIMIT = 100;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly RemoteIdOverview $remoteIdOverview
    ) {
    }

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $parameters = array_merge($request->getQueryParams(), (array)$request->getParsedBody());

        $searchTerm = trim((string)($parameters['searchTerm'] ?? ''));
        $table = (string)($parameters['table'] ?? '');

        $view = $this->moduleTemplateFactory->create($request);
        $view->makeDocHeaderModuleMenu();

        return $view
            ->assignMultiple([
                'searchTerm' => $searchTerm,
                'table' => $table,
                'tables' => $this->remoteIdOverview->getTables(),
                'mappings' => $this->remoteIdOverview->find($searchTerm, $table, self::LIMIT),
                'limit' => self::LIMIT,
            ])
            ->renderResponse('Backend/RemoteIds');
    }
}
