<?php

namespace FriendsOfTYPO3\Interest\Middleware;

use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use FriendsOfTYPO3\Interest\Middleware\Event\HttpResponseEvent;
use FriendsOfTYPO3\Interest\Router\HttpRequestRouter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class RequestMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly EventDispatcher $eventDispatcher,
        private readonly ConnectionPool $connectionPool
    ) {
    }
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        /** @var ExtensionConfiguration $extensionConfiguration */
        $extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class);

        $entryPoint
            = getenv('APP_INTEREST_ENTRY_POINT') !== false
            ? getenv('APP_INTEREST_ENTRY_POINT')
            : $extensionConfiguration->get('interest', 'entryPoint');

        if (
            str_starts_with(
                $request->getRequestTarget(),
                '/' . trim((string)$entryPoint, '/') . '/'
            )
        ) {
            $executionStart = round(microtime(true) * 1000);

            $response = HttpRequestRouter::route($request);

            $response = $this->eventDispatcher->dispatch(
                new HttpResponseEvent($response)
            )->getResponse();

            $executionTime = (int)(round(microtime(true) * 1000) - $executionStart);

            return $this->logRequest($request, $response, $executionTime);
        }

        return $handler->handle($request);
    }

    /**
     * Logs the request in the database and adds the execution time header to the response, if enabled.
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param int $executionTime
     * @return ResponseInterface The response, with the execution time header if header logging is enabled.
     */
    protected function logRequest(
        ServerRequestInterface $request,
        ResponseInterface $response,
        int $executionTime
    ): ResponseInterface {
        /** @var ConfigurationProvider $configuration */
        $configuration = GeneralUtility::makeInstance(ConfigurationProvider::class);
        if ($configuration->isLoggingEnabledForExecutionTime($executionTime)) {
            if ($configuration->isHeaderLoggingEnabled()) {
                $response = $response->withAddedHeader(
                    'x-typo3-interest-ms',
                    (string)$executionTime
                );
            }

            if ($configuration->isDatabaseLoggingEnabled()) {
                /** @var QueryBuilder $queryBuilder */
                $queryBuilder = $this->connectionPool
                    ->getQueryBuilderForTable('tx_interest_log');

                $queryBuilder
                    ->insert('tx_interest_log')
                    ->values([
                        'timestamp' => time(),
                        'execution_time' => $executionTime,
                        'status_code' => $response->getStatusCode(),
                        'method' => $request->getMethod(),
                        'uri' => (string)$request->getUri(),
                        'request_headers' => substr(json_encode($request->getHeaders()), 0, 65535),
                        'request_body' => substr((string)$request->getBody(), 0, 16777215),
                        'response_headers' => substr(json_encode($response->getHeaders()), 0, 65535),
                        'response_body' => substr((string)$response->getBody(), 0, 16777215),
                    ])
                    ->executeStatement();
            }
        }

        return $response;
    }
}
