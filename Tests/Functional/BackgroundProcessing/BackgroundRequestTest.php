<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\BackgroundProcessing;

use FriendsOfTYPO3\Interest\BackgroundProcessing\ProcessJobMessage;
use FriendsOfTYPO3\Interest\BackgroundProcessing\ProcessJobMessageHandler;
use FriendsOfTYPO3\Interest\Domain\Repository\JobRepository;
use FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler\AbstractRecordRequestHandlerTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;

/**
 * Tests requests that are added to the message queue and processed by the command "messenger:consume".
 */
class BackgroundRequestTest extends AbstractRecordRequestHandlerTestCase
{
    private const HEADERS = ['Interest-Background' => 'true'];

    private const EDITOR_HEADERS = ['Authorization' => 'basic ZWRpdG9yOnBhc3N3b3Jk'];

    #[Test]
    public function requestIsProcessedByMessageQueue(): void
    {
        $response = $this->sendJsonRequest(
            'PATCH',
            'pages/BackgroundPage',
            ['pid' => 'RootPage', 'title' => 'Background'],
            202,
            self::HEADERS
        );

        self::assertTrue($response['success']);
        self::assertFalse($this->mappingRepository->exists('BackgroundPage'), 'Record is not created immediately');
        self::assertSame('queued', $this->getJob($response['job'])['status']);

        $this->consumeMessage();

        $uid = $this->mappingRepository->get('BackgroundPage');

        self::assertGreaterThan(0, $uid, 'Record is created');
        self::assertSame(
            [
                'success' => true,
                'job' => $response['job'],
                'status' => 'finished',
                'response' => [
                    'statusCode' => 200,
                    'body' => [
                        'success' => true,
                        'message' => '1 operation completed successfully.',
                        'status' => 'created',
                        'uid' => $uid,
                    ],
                ],
            ],
            $this->getJob($response['job'])
        );
    }

    #[Test]
    public function requestIsProcessedWithPermissionsOfUser(): void
    {
        $allowed = $this->sendJsonRequest(
            'POST',
            'pages/EditorPage',
            ['pid' => 'RootPage', 'title' => 'Editor'],
            202,
            self::EDITOR_HEADERS + self::HEADERS
        );

        $denied = $this->sendJsonRequest(
            'POST',
            'tt_content/EditorContent',
            ['pid' => 'RootPage', 'CType' => 'text'],
            202,
            self::EDITOR_HEADERS + self::HEADERS
        );

        $previousBackendUser = $GLOBALS['BE_USER'] ?? null;

        $this->consumeMessage(2);

        self::assertSame($previousBackendUser, $GLOBALS['BE_USER'] ?? null);
        self::assertSame(200, $this->getJob($allowed['job'])['response']['statusCode']);

        $response = $this->getJob($denied['job'])['response'];

        self::assertGreaterThanOrEqual(400, $response['statusCode']);
        self::assertFalse($response['body']['success']);
        self::assertFalse($this->mappingRepository->exists('EditorContent'));
    }

    #[Test]
    public function jobOfAnotherUserIsNotFound(): void
    {
        $response = $this->sendJsonRequest(
            'DELETE',
            'tt_content/ContentElement',
            [],
            202,
            self::HEADERS
        );

        $this->sendJsonRequest('GET', 'jobs/' . $response['job'], [], 404, self::EDITOR_HEADERS);
        $this->sendJsonRequest('GET', 'jobs/missing', [], 404);
    }

    #[Test]
    public function jobOfDisabledUserIsNotProcessed(): void
    {
        $response = $this->sendJsonRequest('DELETE', 'tt_content/ContentElement', [], 202, self::HEADERS);

        $this
            ->getConnectionPool()
            ->getConnectionForTable('be_users')
            ->update('be_users', ['disable' => 1], ['uid' => 1]);

        $this->consumeMessage();

        self::assertTrue($this->mappingRepository->exists('ContentElement'));
        self::assertSame(401, (new JobRepository())->get($response['job'])?->responseStatusCode);
    }

    #[Test]
    public function dryRunIsPossible(): void
    {
        $response = $this->sendJsonRequest(
            'DELETE',
            'tt_content/ContentElement',
            [],
            202,
            self::HEADERS + ['Interest-Dry-Run' => 'true']
        );

        $this->consumeMessage();

        self::assertTrue($this->getJob($response['job'])['response']['body']['dryRun']);
        self::assertTrue($this->mappingRepository->exists('ContentElement'));
    }

    #[Test]
    public function jobIsOnlyProcessedOnce(): void
    {
        $response = $this->sendJsonRequest('DELETE', 'tt_content/ContentElement', [], 202, self::HEADERS);

        $this->consumeMessage();

        $job = $this->getJob($response['job']);

        $this->get(ProcessJobMessageHandler::class)(new ProcessJobMessage($response['job']));

        self::assertSame('deleted', $job['response']['body']['status']);
        self::assertSame($job, $this->getJob($response['job']));
    }

    #[Test]
    public function oldFinishedJobsAreDeleted(): void
    {
        $jobRepository = new JobRepository();

        $jobs = [];

        foreach (['old' => 8, 'recent' => 6, 'queued' => null] as $name => $days) {
            $jobs[$name] = $jobRepository->add([], 1);

            if ($days !== null) {
                $jobRepository->finish($jobs[$name], 200, '{}');

                $this
                    ->getConnectionPool()
                    ->getConnectionForTable(JobRepository::TABLE_NAME)
                    ->update(
                        JobRepository::TABLE_NAME,
                        ['finished' => time() - $days * 86400],
                        ['identifier' => $jobs[$name]]
                    );
            }
        }

        $this->sendJsonRequest('DELETE', 'tt_content/ContentElement', [], 202, self::HEADERS);

        self::assertNull($jobRepository->get($jobs['old']));
        self::assertNotNull($jobRepository->get($jobs['recent']));
        self::assertNotNull($jobRepository->get($jobs['queued']));
    }

    private function getJob(string $identifier): array
    {
        return $this->sendJsonRequest('GET', 'jobs/' . $identifier);
    }

    private function consumeMessage(int $count = 1): void
    {
        $commandTester = new CommandTester(
            $this->get(CommandRegistry::class)->getCommandByIdentifier('messenger:consume')
        );

        $commandTester->execute(['receivers' => ['doctrine'], '--limit' => $count, '--time-limit' => 10]);
    }
}
