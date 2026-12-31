<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Router;

use FriendsOfTYPO3\Interest\Authentication\HttpBackendUserAuthentication;
use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AbstractException;
use FriendsOfTYPO3\Interest\RequestHandler\AuthenticateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\CreateOrUpdateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\CreateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\DeleteRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\AbstractRequestHandlerException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\UnauthorizedAccessException;
use FriendsOfTYPO3\Interest\RequestHandler\ExceptionConverter\OperationToRequestHandlerExceptionConverter;
use FriendsOfTYPO3\Interest\RequestHandler\UpdateRequestHandler;
use FriendsOfTYPO3\Interest\Router\Event\HttpRequestRouterHandleByEvent;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\Controller\TypoScriptFrontendController;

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

        if ($entryPoint === '') {
            $entryPointParts = [];
        } else {
            $entryPointParts = explode(
                '/',
                $entryPoint
            );
        }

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

            return self::handleByMethod($request, $entryPointParts);
        } catch (AbstractRequestHandlerException $requestHandlerException) {
            return GeneralUtility::makeInstance(
                JsonResponse::class,
                [
                    'success' => false,
                    'message' => $requestHandlerException->getMessage(),
                ],
                $requestHandlerException->getCode()
            );
        } catch (\Throwable $throwable) {
            $message = 'An unexpected error occurred. See the TYPO3 log for details.';

            $trace = [];

            GeneralUtility::makeInstance(LogManager::class)
                ->getLogger(self::class)
                ->error('Error when handling request: ' . $throwable->getMessage(), ['exception' => $throwable]);

            // The error might reveal internal information.
            if (Environment::getContext()->isDevelopment()) {
                $message = 'An exception occurred: ' . $throwable->getMessage();

                $trace = self::generateExceptionTrace($throwable);
            }

            return GeneralUtility::makeInstance(
                JsonResponse::class,
                [
                    'success' => false,
                    'message' => $message,
                    'trace' => $trace,
                ],
                500
            );
        }
    }

    /**
     * Necessary initialization.
     */
    protected static function initialize(ServerRequestInterface $request)
    {
        Bootstrap::initializeBackendUser(HttpBackendUserAuthentication::class, $request);

        self::bootFrontendController($request);

        Bootstrap::loadExtTables();

        $GLOBALS['LANG'] = $GLOBALS['LANG']
            ?? GeneralUtility::makeInstance(LanguageServiceFactory::class)->create('default');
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

    /**
     * Booting up TSFE to make TSFE->sys_page available for ResourceFactory.
     *
     * @param ServerRequestInterface $request
     */
    protected static function bootFrontendController(ServerRequestInterface $request): void
    {
        /** @var Site $site */
        $site = $request->getAttribute('site', null);
        $frontendUser = GeneralUtility::makeInstance(FrontendUserAuthentication::class);
        $controller = GeneralUtility::makeInstance(
            TypoScriptFrontendController::class,
            GeneralUtility::makeInstance(Context::class),
            $site,
            $site->getDefaultLanguage(),
            new PageArguments($site->getRootPageId(), '0', []),
            $frontendUser
        );
        if (!isset($GLOBALS['TSFE']) || !$GLOBALS['TSFE'] instanceof TypoScriptFrontendController) {
            $GLOBALS['TSFE'] = $controller;
        }
        // @extensionScannerIgnoreLine
        if (!$GLOBALS['TSFE']->sys_page instanceof PageRepository) {
            // @extensionScannerIgnoreLine
            $GLOBALS['TSFE']->sys_page = GeneralUtility::makeInstance(PageRepository::class);
        }
    }
}
