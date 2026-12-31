<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Router;

use FriendsOfTYPO3\Interest\Authentication\HttpBackendUserAuthentication;
use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AbstractException;
use FriendsOfTYPO3\Interest\RequestHandler\AbstractRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\AuthenticateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\CreateOrUpdateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\CreateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\DeleteRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\AbstractRequestHandlerException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\UnauthorizedAccessException;
use FriendsOfTYPO3\Interest\RequestHandler\ExceptionConverter\OperationToRequestHandlerExceptionConverter;
use FriendsOfTYPO3\Interest\RequestHandler\JobRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\OpenApiRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\UpdateRequestHandler;
use FriendsOfTYPO3\Interest\Router\Event\HttpRequestRouterHandleByEvent;
use FriendsOfTYPO3\Interest\Utility\ErrorUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Routes requests to the correct handler and converts exceptions to responses.
 */
class HttpRequestRouter
{
    /**
     * Route the request to correct handler.
     *
     * @return ResponseInterface
     * @throws UnauthorizedAccessException if the user can't be authenticated.
     */
    public static function route(ServerRequestInterface $request): ResponseInterface
    {
        $entryPointPath = GeneralUtility::makeInstance(ConfigurationProvider::class)->getEntryPointPath();

        // The request target includes the query string, which is not a part of the entry point.
        $requestPath = explode('?', $request->getRequestTarget(), 2)[0];

        $entryPoint = substr($requestPath, strlen($entryPointPath));

        $entryPointParts = $entryPoint === '' ? [] : explode(
            '/',
            $entryPoint
        );

        try {
            self::initialize($request);

            if (($entryPointParts[0] ?? null) === 'authenticate') {
                if (strtolower($request->getMethod()) !== 'post') {
                    throw new UnauthorizedAccessException(
                        'Authorization endpoint requires POST method.',
                        $request
                    );
                }

                return GeneralUtility::makeInstance(
                    AuthenticateRequestHandler::class,
                    $entryPointParts,
                    $request
                )->handle();
            }

            $getRequestHandlerClass = self::resolveGetRequestHandler($request, $entryPointParts);

            if ($getRequestHandlerClass !== null) {
                return GeneralUtility::makeInstance($getRequestHandlerClass, $entryPointParts, $request)->handle();
            }

            return self::handleByMethod($request, $entryPointParts);
        } catch (\Throwable $throwable) {
            return self::createErrorResponse($throwable);
        }
    }

    /**
     * Returns the response for an exception. Details about unexpected errors are only written to the log.
     *
     * @param \Throwable $throwable
     * @return ResponseInterface
     * @internal
     */
    public static function createErrorResponse(\Throwable $throwable): ResponseInterface
    {
        if ($throwable instanceof AbstractRequestHandlerException) {
            return GeneralUtility::makeInstance(
                JsonResponse::class,
                [
                    'success' => false,
                    'message' => $throwable->getMessage(),
                ],
                $throwable->getCode()
            );
        }

        $trace = [];

        if (Environment::getContext()->isDevelopment()) {
            $trace = self::generateExceptionTrace($throwable);
        }

        return GeneralUtility::makeInstance(
            JsonResponse::class,
            [
                'success' => false,
                'message' => ErrorUtility::logUnexpectedError($throwable),
                'trace' => $trace,
            ],
            500
        );
    }

    /**
     * Returns the request handler for a GET request. They can't be used for records.
     *
     * @param ServerRequestInterface $request
     * @param array $entryPointParts
     * @return class-string<AbstractRequestHandler>|null Null if the request can't be handled.
     */
    private static function resolveGetRequestHandler(
        ServerRequestInterface $request,
        array $entryPointParts
    ): ?string {
        if (strtoupper($request->getMethod()) !== 'GET') {
            return null;
        }

        return match (true) {
            $entryPointParts === ['openapi.json'] => OpenApiRequestHandler::class,
            count($entryPointParts) === 2 && $entryPointParts[0] === 'jobs' => JobRequestHandler::class,
            default => null,
        };
    }

    /**
     * Necessary initialization.
     */
    protected static function initialize(ServerRequestInterface $request)
    {
        Bootstrap::initializeBackendUser(HttpBackendUserAuthentication::class, $request);

        Bootstrap::loadExtTables();

        $GLOBALS['LANG'] ??= GeneralUtility::makeInstance(LanguageServiceFactory::class)->create('default');
    }

    /**
     * @param \Throwable $throwable
     * @return array
     */
    protected static function generateExceptionTrace(\Throwable $throwable): array
    {
        $trace = [];

        $currentThrowable = $throwable;

        do {
            $trace = array_merge(
                $trace,
                [
                    $currentThrowable->getMessage() => [[
                        'file' => $currentThrowable->getFile(),
                        'line' => $currentThrowable->getLine(),
                    ], $currentThrowable->getTrace()],
                ]
            );

            $currentThrowable = $currentThrowable->getPrevious();
        } while ($currentThrowable);

        return $trace;
    }

    /**
     * Handle a request depending on REST-compatible HTTP method.
     *
     * @param ServerRequestInterface $request
     * @param array $entryPointParts
     * @return ResponseInterface
     * @internal
     * phpcs:disable Squiz.Commenting.FunctionCommentThrowTag
     */
    public static function handleByMethod(ServerRequestInterface $request, array $entryPointParts): ResponseInterface
    {
        $event = GeneralUtility::makeInstance(EventDispatcher::class)->dispatch(
            new HttpRequestRouterHandleByEvent($request, $entryPointParts)
        );

        try {
            switch (strtoupper($event->getRequest()->getMethod())) {
                case 'POST':
                    return GeneralUtility::makeInstance(
                        CreateRequestHandler::class,
                        $event->getEntryPointParts(),
                        $event->getRequest()
                    )->handle();
                case 'PUT':
                    return GeneralUtility::makeInstance(
                        UpdateRequestHandler::class,
                        $event->getEntryPointParts(),
                        $event->getRequest()
                    )->handle();
                case 'PATCH':
                    return GeneralUtility::makeInstance(
                        CreateOrUpdateRequestHandler::class,
                        $event->getEntryPointParts(),
                        $event->getRequest()
                    )->handle();
                case 'DELETE':
                    return GeneralUtility::makeInstance(
                        DeleteRequestHandler::class,
                        $event->getEntryPointParts(),
                        $event->getRequest()
                    )->handle();
            }
        } catch (AbstractException $dataHandlingException) {
            throw OperationToRequestHandlerExceptionConverter::convert($dataHandlingException, $request);
        }

        return GeneralUtility::makeInstance(
            JsonResponse::class,
            [
                'success' => false,
                'message' => 'Method not allowed.',
            ],
            405
        );
    }
}
