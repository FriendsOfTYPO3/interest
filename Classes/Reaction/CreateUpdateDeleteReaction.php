<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Reaction;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AbstractException;
use FriendsOfTYPO3\Interest\RequestHandler\CreateOrUpdateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\CreateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\DeleteRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\AbstractRequestHandlerException;
use FriendsOfTYPO3\Interest\RequestHandler\ExceptionConverter\OperationToRequestHandlerExceptionConverter;
use FriendsOfTYPO3\Interest\RequestHandler\UpdateRequestHandler;
use FriendsOfTYPO3\Interest\Router\Event\HttpRequestRouterHandleByEvent;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Reactions\Model\ReactionInstruction;
use TYPO3\CMS\Reactions\Reaction\ReactionInterface;

class CreateUpdateDeleteReaction implements ReactionInterface
{
    public function __construct(private readonly EventDispatcher $eventDispatcher)
    {
    }
    public static function getType(): string
    {
        return 'interest-create-update-delete';
    }

    public static function getDescription(): string
    {
        return 'Interest operation (create, update, or delete)';
    }

    public static function getIconIdentifier(): string
    {
        return 'ext-interest-cud-reaction';
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag
    public function react(
        ServerRequestInterface $request,
        array $payload,
        ReactionInstruction $reaction
    ): ResponseInterface {
        if ($payload === []) {
            return GeneralUtility::makeInstance(
                JsonResponse::class,
                [
                    'success' => false,
                    'message' => 'Empty payload or JSON parse error.',
                ],
                405
            );
        }

        if (($payload['method'] ?? '') === '') {
            return GeneralUtility::makeInstance(
                JsonResponse::class,
                [
                    'success' => false,
                    'message' => 'No method provided',
                ],
                405
            );
        }

        $event = $this->eventDispatcher->dispatch(
            new HttpRequestRouterHandleByEvent((clone $request)->withMethod(strtoupper((string)$payload['method'])), [])
        );

        try {
            $response = $this->handleByMethod($event, $payload);
        } catch (AbstractException $dataHandlingException) {
            $requestHandlerException = OperationToRequestHandlerExceptionConverter::convert(
                $dataHandlingException,
                $request
            );

            if (!$requestHandlerException instanceof AbstractRequestHandlerException) {
                throw $requestHandlerException;
            }

            return $this->createErrorResponse($requestHandlerException);
        } catch (AbstractRequestHandlerException $requestHandlerException) {
            return $this->createErrorResponse($requestHandlerException);
        }

        if ($response instanceof ResponseInterface) {
            return $response;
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
     * Passes the payload to the request handler for the request method.
     *
     * @param HttpRequestRouterHandleByEvent $event
     * @param array $payload
     * @return ResponseInterface|null Null if the request method is not supported.
     */
    protected function handleByMethod(HttpRequestRouterHandleByEvent $event, array $payload): ?ResponseInterface
    {
        $handlerClassName = match (strtoupper($event->getRequest()->getMethod())) {
            'POST' => CreateRequestHandler::class,
            'PUT' => UpdateRequestHandler::class,
            'PATCH' => CreateOrUpdateRequestHandler::class,
            'DELETE' => DeleteRequestHandler::class,
            default => null,
        };

        if ($handlerClassName === null) {
            return null;
        }

        return GeneralUtility::makeInstance(
            $handlerClassName,
            $event->getEntryPointParts(),
            $event->getRequest(),
            $payload
        )->handle();
    }

    /**
     * Returns a JSON error response with the exception's message and HTTP status code, as for REST requests.
     *
     * @param AbstractRequestHandlerException $exception
     * @return ResponseInterface
     */
    protected function createErrorResponse(AbstractRequestHandlerException $exception): ResponseInterface
    {
        return GeneralUtility::makeInstance(
            JsonResponse::class,
            [
                'success' => false,
                'message' => $exception->getMessage(),
            ],
            $exception->getCode()
        );
    }
}
