<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\RequestHandler;

use FriendsOfTYPO3\Interest\BackgroundProcessing\JobStatus;
use FriendsOfTYPO3\Interest\Domain\Repository\JobRepository;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\NotFoundException;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Returns the status of a request that is processed in the background.
 */
class JobRequestHandler extends AbstractRequestHandler
{
    /**
     * @return ResponseInterface
     * @throws NotFoundException if the job doesn't exist or belongs to another user.
     */
    public function handle(): ResponseInterface
    {
        /** @var BackendUserAuthentication $backendUser */
        $backendUser = $GLOBALS['BE_USER'];

        $identifier = $this->entryPointParts[1] ?? '';

        $job = GeneralUtility::makeInstance(JobRepository::class)->get($identifier);

        if (
            $job === null
            || ($job->backendUserId !== (int)($backendUser->user['uid'] ?? 0) && !$backendUser->isAdmin())
        ) {
            throw new NotFoundException('The job "' . $identifier . '" doesn\'t exist.', $this->request);
        }

        $data = ['success' => true, 'job' => $job->identifier, 'status' => $job->status->value];

        if ($job->status === JobStatus::Finished) {
            $data['response'] = ['statusCode' => $job->responseStatusCode, 'body' => $job->response];
        }

        return GeneralUtility::makeInstance(JsonResponse::class, $data);
    }
}
