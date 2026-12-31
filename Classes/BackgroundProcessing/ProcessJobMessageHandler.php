<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\BackgroundProcessing;

use FriendsOfTYPO3\Interest\Authentication\HttpBackendUserAuthentication;
use FriendsOfTYPO3\Interest\Context as InterestContext;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AbstractException;
use FriendsOfTYPO3\Interest\Domain\Repository\JobRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\RequestHandler\AbstractRecordRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\UnauthorizedAccessException;
use FriendsOfTYPO3\Interest\RequestHandler\ExceptionConverter\OperationToRequestHandlerExceptionConverter;
use FriendsOfTYPO3\Interest\Router\HttpRequestRouter;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Processes a request as the backend user who sent it.
 */
#[AsMessageHandler]
class ProcessJobMessageHandler
{
    public function __construct(
        private readonly JobRepository $jobRepository,
        private readonly Context $context,
        private readonly CacheManager $cacheManager,
        private readonly LanguageServiceFactory $languageServiceFactory
    ) {
    }

    public function __invoke(ProcessJobMessage $message): void
    {
        // Do nothing if the message has been delivered twice.
        if (!$this->jobRepository->start($message->jobIdentifier)) {
            return;
        }

        $job = $this->jobRepository->get($message->jobIdentifier);

        if ($job === null) {
            return;
        }

        $previousBackendUser = $GLOBALS['BE_USER'] ?? null;
        $previousLanguageService = $GLOBALS['LANG'] ?? null;
        $previousUserAspect = $this->context->getAspect('backend.user');
        $previousWorkspaceAspect = $this->context->getAspect('workspace');

        // The process might be running for a long time, while records are changed by others.
        $this->clearCaches();

        try {
            $response = $this->process($job);
        } finally {
            $GLOBALS['BE_USER'] = $previousBackendUser;
            $GLOBALS['LANG'] = $previousLanguageService;

            $this->context->setAspect('backend.user', $previousUserAspect);
            $this->context->setAspect('workspace', $previousWorkspaceAspect);

            InterestContext::setDisableReferenceIndex(false);

            $this->clearCaches();
        }

        $this->jobRepository->finish(
            $job->identifier,
            $response->getStatusCode(),
            (string)$response->getBody()
        );
    }

    private function process(Job $job): ResponseInterface
    {
        $request = new ServerRequest('/', 'POST', 'php://temp', $job->request['headers']);
        $request = $request->withQueryParams($job->request['queryParameters']);

        try {
            $this->initializeBackendUser($job, $request);

            /** @var class-string<AbstractRecordRequestHandler> $requestHandlerClass */
            $requestHandlerClass = $job->request['requestHandler'];

            return GeneralUtility::makeInstance(
                $requestHandlerClass,
                $job->request['entryPointParts'],
                $request,
                $job->request['body']
            )->handle();
        } catch (AbstractException $exception) {
            return HttpRequestRouter::createErrorResponse(
                OperationToRequestHandlerExceptionConverter::convert($exception, $request)
            );
        } catch (\Throwable $throwable) {
            return HttpRequestRouter::createErrorResponse($throwable);
        }
    }

    /**
     * @param Job $job
     * @param ServerRequest $request
     * @throws UnauthorizedAccessException if the user has been deleted or disabled.
     */
    private function initializeBackendUser(Job $job, ServerRequest $request): void
    {
        $backendUser = GeneralUtility::makeInstance(HttpBackendUserAuthentication::class);

        if (!$backendUser->authenticateByUid($job->backendUserId)) {
            throw new UnauthorizedAccessException('The backend user doesn\'t exist or is disabled.', $request);
        }

        $GLOBALS['BE_USER'] = $backendUser;
        $GLOBALS['LANG'] = $this->languageServiceFactory->createFromUserPreferences($backendUser);

        $this->context->setAspect('backend.user', new UserAspect($backendUser));
        $this->context->setAspect('workspace', new WorkspaceAspect($backendUser->workspace));
    }

    private function clearCaches(): void
    {
        RemoteIdMappingRepository::clearCache();

        $this->cacheManager->getCache('runtime')->flush();
    }
}
