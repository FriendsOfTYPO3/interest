<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\BackgroundProcessing;

use FriendsOfTYPO3\Interest\Domain\Repository\JobRepository;
use FriendsOfTYPO3\Interest\RequestHandler\AbstractRecordRequestHandler;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

/**
 * Adds requests to TYPO3's message queue.
 */
#[Autoconfigure(public: true)]
class JobQueue
{
    /**
     * Number of seconds to keep finished jobs, so their response can be retrieved.
     */
    private const KEEP_FINISHED = 7 * 86400;

    public function __construct(
        private readonly JobRepository $jobRepository,
        private readonly MessageBusInterface $messageBus
    ) {
    }

    /**
     * @param class-string<AbstractRecordRequestHandler> $requestHandler
     * @param string[] $entryPointParts
     * @param array<string, mixed> $queryParameters
     * @param array<string, string[]> $headers
     * @param array<string, mixed> $body The decoded JSON request body.
     * @return string The identifier of the job.
     */
    public function add(
        string $requestHandler,
        array $entryPointParts,
        array $queryParameters,
        array $headers,
        array $body
    ): string {
        $this->jobRepository->deleteFinishedBefore(time() - self::KEEP_FINISHED);

        $identifier = $this->jobRepository->add(
            [
                'requestHandler' => $requestHandler,
                'entryPointParts' => $entryPointParts,
                'queryParameters' => $queryParameters,
                'headers' => $headers,
                'body' => $body,
            ],
            (int)($GLOBALS['BE_USER']->user['uid'] ?? 0)
        );

        // Name the transport explicitly, as some versions of TYPO3 also send messages to the default transport, which
        // would process the request immediately. The transport is configured in ext_localconf.php.
        $transport = $GLOBALS['TYPO3_CONF_VARS']['SYS']['messenger']['routing'][ProcessJobMessage::class];

        $this->messageBus->dispatch(
            new ProcessJobMessage($identifier),
            [new TransportNamesStamp((array)$transport)]
        );

        return $identifier;
    }
}
