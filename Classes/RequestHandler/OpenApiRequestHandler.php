<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\RequestHandler;

use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use FriendsOfTYPO3\Interest\OpenApi\OpenApiFactory;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\UnauthorizedAccessException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Returns a description of the REST API in the OpenAPI format.
 */
class OpenApiRequestHandler extends AbstractRequestHandler
{
    /**
     * @return ResponseInterface
     * @throws UnauthorizedAccessException
     */
    public function handle(): ResponseInterface
    {
        if (!$GLOBALS['BE_USER']->isAuthenticated()) {
            throw new UnauthorizedAccessException('Basic login failed.', $this->request);
        }

        $entryPointPath = GeneralUtility::makeInstance(ConfigurationProvider::class)->getEntryPointPath();

        $serverUrl = (string)$this->request->getUri()->withPath($entryPointPath)->withQuery('');

        return GeneralUtility::makeInstance(
            JsonResponse::class,
            GeneralUtility::makeInstance(OpenApiFactory::class)->create($serverUrl)
        );
    }
}
