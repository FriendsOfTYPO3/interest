<?php

namespace FriendsOfTYPO3\Interest\Middleware;

use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use FriendsOfTYPO3\Interest\Middleware\Event\HttpResponseEvent;
use FriendsOfTYPO3\Interest\Router\HttpRequestRouter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class RequestMiddleware implements MiddlewareInterface
{
    /**
     * Replaces credentials and tokens in the database log.
     */
    protected const REDACTED = '[redacted]';

    /**
     * Headers containing credentials or tokens. Lowercase, with dashes.
     */
    protected const SENSITIVE_HEADERS = [
        'authorization',
        'cookie',
        'proxy-authorization',
        'redirect-http-authorization',
        'set-cookie',
    ];

    public function __construct(
        private readonly EventDispatcher $eventDispatcher,
        private readonly ConnectionPool $connectionPool
    ) {
    }
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $entryPointPath = GeneralUtility::makeInstance(ConfigurationProvider::class)->getEntryPointPath();

        if (str_starts_with($request->getRequestTarget(), $entryPointPath)) {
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
                $requestHeaders = $request->getHeaders();
                $responseHeaders = $response->getHeaders();
                $responseBody = (string)$response->getBody();

                if (!$configuration->isCredentialLoggingEnabled()) {
                    $requestHeaders = $this->redactHeaders($requestHeaders);
                    $responseHeaders = $this->redactHeaders($responseHeaders);
                    $responseBody = $this->redactResponseBody($responseBody);
                }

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
                        'request_headers' => substr((string)json_encode($requestHeaders), 0, 65535),
                        'request_body' => substr((string)$request->getBody(), 0, 16777215),
                        'response_headers' => substr((string)json_encode($responseHeaders), 0, 65535),
                        'response_body' => substr($responseBody, 0, 16777215),
                    ])
                    ->executeStatement();

                $this->deleteOldLogEntries($configuration->getLogDays());
            }
        }

        return $response;
    }

    /**
     * Deletes entries from the database log.
     *
     * @param int $days The number of days to keep entries. Zero means that they are kept forever.
     */
    protected function deleteOldLogEntries(int $days): void
    {
        if ($days === 0) {
            return;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_interest_log');

        $queryBuilder
            ->delete('tx_interest_log')
            ->where($queryBuilder->expr()->lt('timestamp', time() - $days * 86400))
            ->executeStatement();
    }

    /**
     * Redacts the values of headers containing credentials or tokens. In authorization headers, the scheme is kept,
     * e.g. "Basic [redacted]".
     *
     * @param array<string, string[]> $headers
     * @return array<string, string[]>
     */
    protected function redactHeaders(array $headers): array
    {
        foreach ($headers as $name => $values) {
            $normalizedName = str_replace('_', '-', strtolower($name));

            if (!in_array($normalizedName, self::SENSITIVE_HEADERS, true)) {
                continue;
            }

            foreach ($values as $key => $value) {
                if (
                    str_ends_with($normalizedName, 'authorization')
                    && preg_match('/^(\S+)\s+\S/', $value, $matches) === 1
                ) {
                    $headers[$name][$key] = $matches[1] . ' ' . self::REDACTED;

                    continue;
                }

                $headers[$name][$key] = self::REDACTED;
            }
        }

        return $headers;
    }

    /**
     * Redacts the token in the response body of authentication requests.
     *
     * @param string $body
     * @return string
     */
    protected function redactResponseBody(string $body): string
    {
        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $body;
        }

        if (!is_array($data) || !isset($data['token'])) {
            return $body;
        }

        $data['token'] = self::REDACTED;

        return (string)json_encode($data);
    }
}
