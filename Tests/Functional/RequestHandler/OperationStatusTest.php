<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Tests that the response tells what happened to each record.
 */
class OperationStatusTest extends AbstractRecordRequestHandlerTestCase
{
    #[Test]
    public function statusOfSingleRecordIsReturned(): void
    {
        $record = ['pid' => 'RootPage', 'CType' => 'text', 'header' => 'First'];

        $created = $this->sendRequest('PATCH', 'tt_content/Status', $record);

        $uid = $this->mappingRepository->get('Status');

        self::assertGreaterThan(0, $uid);
        self::assertSame(
            [
                'success' => true,
                'message' => '1 operation completed successfully.',
                'status' => 'created',
                'uid' => $uid,
            ],
            $created
        );

        // The first update is executed, as creating the record is another operation.
        $record['header'] = 'Second';

        self::assertSame(
            ['updated', $uid],
            $this->getStatus($this->sendRequest('PATCH', 'tt_content/Status', $record))
        );

        self::assertSame(
            ['unchanged', $uid],
            $this->getStatus($this->sendRequest('PATCH', 'tt_content/Status', $record))
        );

        self::assertSame(['deleted', null], $this->getStatus($this->sendRequest('DELETE', 'tt_content/Status')));
    }

    #[Test]
    public function deferredRecordNamesTheRecordItIsWaitingFor(): void
    {
        $response = $this->sendRequest('POST', 'tt_content/Child', ['pid' => 'LaterPage', 'CType' => 'text']);

        self::assertTrue($response['success']);
        self::assertSame('deferred', $response['status']);
        self::assertSame('LaterPage', $response['waitingFor']);
        self::assertArrayNotHasKey('uid', $response);

        $response = $this->sendRequest('POST', 'pages/LaterPage', ['pid' => 'RootPage', 'title' => 'Later']);

        self::assertSame('created', $response['status']);

        $response = $this->sendRequest('PUT', 'tt_content/Child', ['header' => 'Child']);

        self::assertSame('updated', $response['status'], 'Deferred record has been created');
    }

    #[Test]
    public function statusOfEachRecordInBatchIsReturned(): void
    {
        $response = $this->sendRequest('POST', 'tt_content', [
            'BatchA' => ['pid' => 'RootPage', 'CType' => 'text'],
            'BatchB' => ['pid' => 'LaterPage', 'CType' => 'text'],
        ]);

        self::assertTrue($response['success']);
        self::assertSame('2 operations completed successfully.', $response['message']);
        self::assertSame(2, $response['total']);
        self::assertSame(2, $response['successful']);
        self::assertSame(0, $response['unsuccessful']);

        self::assertSame(
            [
                'BatchA' => [
                    '' => [
                        '' => [
                            'success' => true,
                            'status' => 'created',
                            'uid' => $this->mappingRepository->get('BatchA'),
                        ],
                    ],
                ],
                'BatchB' => [
                    '' => [
                        '' => [
                            'success' => true,
                            'status' => 'deferred',
                            'waitingFor' => 'LaterPage',
                        ],
                    ],
                ],
            ],
            $response['statuses']['tt_content']
        );
    }

    #[Test]
    public function failedRecordDoesNotAffectOthersInBatch(): void
    {
        $response = $this->sendRequest(
            'POST',
            'tt_content',
            [
                'BatchA' => ['en' => ['live' => ['pid' => 'RootPage', 'CType' => 'text']]],
                'BatchB' => ['xx' => ['live' => ['pid' => 'RootPage', 'CType' => 'text']]],
                'ContentElement' => ['en' => ['live' => ['pid' => 'RootPage', 'CType' => 'text']]],
                'BatchC' => ['en' => ['live' => ['pid' => 'RootPage', 'CType' => 'text']]],
            ],
            207
        );

        $statuses = $response['statuses']['tt_content'];

        self::assertFalse($response['success']);
        self::assertSame(2, $response['successful']);
        self::assertSame(2, $response['unsuccessful']);
        self::assertSame('created', $statuses['BatchA']['en']['live']['status']);
        self::assertSame('created', $statuses['BatchC']['en']['live']['status']);
        self::assertSame('failed', $statuses['BatchB']['xx']['live']['status']);
        self::assertSame(400, $statuses['BatchB']['xx']['live']['code']);
        self::assertSame(409, $statuses['ContentElement']['en']['live']['code']);
    }

    private function getStatus(array $response): array
    {
        return [$response['status'], $response['uid'] ?? null];
    }

    private function sendRequest(string $method, string $url, array $data = [], int $expectedStatusCode = 200): array
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/' . $url))
                ->withMethod($method)
                ->withHeader('Authorization', 'basic ' . base64_encode('admin:password'))
                ->withBody((new StreamFactory())->createStream((string)json_encode(['data' => $data])))
        );

        self::assertSame($expectedStatusCode, $response->getStatusCode(), (string)$response->getBody());

        return json_decode((string)$response->getBody(), true);
    }
}
