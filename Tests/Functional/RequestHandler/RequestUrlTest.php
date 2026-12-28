<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Tests the ways to supply table, remote ID, language, and workspace in the URL.
 */
class RequestUrlTest extends AbstractRecordRequestHandlerTestCase
{
    public static function urlDataProvider(): array
    {
        return [
            'no language' => ['tt_content/Url1', 'Url1', 0],
            'language in path' => ['tt_content/Url2/de', 'Url2|||L1', 1],
            'language and workspace in path' => ['tt_content/Url3/de/0', 'Url3|||L1', 1],
            'language in query string' => ['tt_content/Url4?language=de', 'Url4|||L1', 1],
            'workspace in query string' => ['tt_content/Url5?workspace=0', 'Url5', 0],
            'language and workspace in query string' => [
                'tt_content/Url6?language=de&workspace=0',
                'Url6|||L1',
                1,
            ],
            'live workspace in path' => ['tt_content/Url8/de/live', 'Url8|||L1', 1],
            'live workspace in query string' => ['tt_content/Url9?workspace=live', 'Url9', 0],
            'unknown parameter in query string' => ['tt_content/Url7?unknown=a/b', 'Url7', 0],
        ];
    }

    #[Test]
    #[DataProvider('urlDataProvider')]
    public function recordIsCreatedUsingUrl(string $url, string $expectedRemoteId, int $expectedLanguageId): void
    {
        $response = $this->sendRequest($url, '{"data":{"pid":"RootPage","CType":"text","header":"Test"}}');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($expectedLanguageId, $this->getLanguageId($expectedRemoteId));
    }

    #[Test]
    public function recordsInBatchRequestAreCreatedUsingLanguageInQueryString(): void
    {
        $response = $this->sendRequest(
            'tt_content?language=de',
            '{"data":{"UrlBatch":{"pid":"RootPage","CType":"text","header":"Test"}}}'
        );

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(1, $this->getLanguageId('UrlBatch|||L1'));
    }

    public static function unsupportedWorkspaceDataProvider(): array
    {
        $record = '{"pid":"RootPage","CType":"text","header":"Test"}';

        return [
            'ID in path' => ['tt_content/Unsupported/de/1', '{"data":' . $record . '}'],
            'name in path' => ['tt_content/Unsupported/de/draft', '{"data":' . $record . '}'],
            'ID in query string' => ['tt_content/Unsupported?workspace=1', '{"data":' . $record . '}'],
            'name in query string' => ['tt_content/Unsupported?workspace=draft', '{"data":' . $record . '}'],
            'ID in body' => ['tt_content/Unsupported', '{"workspace":1,"data":' . $record . '}'],
            'name in data' => ['tt_content/Unsupported', '{"data":{"en":{"draft":' . $record . '}}}'],
        ];
    }

    #[Test]
    #[DataProvider('unsupportedWorkspaceDataProvider')]
    public function requestForUnsupportedWorkspaceIsRejected(string $url, string $body): void
    {
        $response = $this->sendRequest($url, $body);

        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());

        $count = $this
            ->getConnectionPool()
            ->getConnectionForTable('tt_content')
            ->count('*', 'tt_content', ['header' => 'Test']);

        self::assertSame(0, $count, 'No record is created');
    }

    #[Test]
    public function queryStringIsIgnoredWhenAuthenticating(): void
    {
        $response = $this->sendRequest(
            'authenticate?unknown=1',
            '',
            'basic ' . base64_encode('admin:password')
        );

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertArrayHasKey('token', json_decode((string)$response->getBody(), true));
    }

    protected function sendRequest(string $url, string $body, ?string $authorizationValue = null): ResponseInterface
    {
        $authorizationValue ??= self::requestAuthenticationDataProvider()['admin user with bearer token'][1];

        return $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/' . $url))
                ->withMethod('POST')
                ->withHeader('Authorization', $authorizationValue)
                ->withBody((new StreamFactory())->createStream($body))
        );
    }

    /**
     * @param string $remoteId The remote ID, including language.
     * @return int The language ID of the content element with the remote ID.
     */
    protected function getLanguageId(string $remoteId): int
    {
        $uid = $this->mappingRepository->get($remoteId);

        self::assertGreaterThan(0, $uid, 'Remote ID "' . $remoteId . '" exists');

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tt_content');

        $queryBuilder->getRestrictions()->removeAll();

        return (int)$queryBuilder
            ->select('sys_language_uid')
            ->from('tt_content')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid)))
            ->executeQuery()
            ->fetchOne();
    }
}
