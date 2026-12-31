<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Tests that mistakes in a request result in a helpful response, and not in a server error.
 */
class InvalidRequestTest extends AbstractRecordRequestHandlerTestCase
{
    protected array $testExtensionsToLoad = [
        'friendsoftypo3/interest',
        __DIR__ . '/../Fixtures/Extensions/interest_test',
    ];

    private const AUTHORIZATION = 'basic YWRtaW46cGFzc3dvcmQ=';

    public static function invalidRequestDataProvider(): array
    {
        $url = 'tt_content/Invalid';
        $body = '{"data":{"pid":"RootPage","CType":"text"}}';

        return [
            'bearer without token' => [$url, 'Bearer', $body, 401, 'No bearer token'],
            'basic without credentials' => [$url, 'Basic', $body, 400, 'Missing ":"'],
            'credentials not Base64' => [$url, 'Basic %%%', $body, 401, 'Base64'],
            'credentials without password' => [$url, 'Basic ' . base64_encode('admin'), $body, 400, 'Missing ":"'],
            'incomplete JSON' => [$url, self::AUTHORIZATION, '{"data": {', 400, 'Invalid JSON'],
            'JSON string' => [$url, self::AUTHORIZATION, '"data"', 400, 'Invalid JSON'],
            'incomplete JSON in data' => [$url, self::AUTHORIZATION, '{"data":"{"}', 400, 'Invalid JSON'],
            'incomplete JSON in metadata' => [$url, self::AUTHORIZATION, '{"metaData":"{"}', 400, 'Invalid JSON'],
            'invalid file name' => [
                'sys_file/Invalid',
                self::AUTHORIZATION,
                '{"data":{"name":"invalid.php","fileData":"SW52YWxpZA=="}}',
                400,
                'Invalid file name: "invalid.php"',
            ],
            'no file name' => [
                'sys_file/Invalid',
                self::AUTHORIZATION,
                '{"data":{"fileData":"SW52YWxpZA=="}}',
                400,
                'Empty file name',
            ],
            'unknown field' => [
                $url,
                self::AUTHORIZATION,
                '{"data":{"pid":"RootPage","heading":"Wrong"}}',
                409,
                'Unknown field(s) in field list: heading (',
            ],
            'unknown language' => [$url . '/xx', self::AUTHORIZATION, $body, 400, 'language "xx"'],
        ];
    }

    #[Test]
    #[DataProvider('invalidRequestDataProvider')]
    public function mistakeIsExplained(
        string $url,
        string $authorization,
        string $body,
        int $expectedStatusCode,
        string $expectedMessage
    ): void {
        $response = $this->sendRequest($url, $authorization, $body);

        $data = json_decode((string)$response->getBody(), true);

        self::assertSame($expectedStatusCode, $response->getStatusCode(), (string)$response->getBody());
        self::assertFalse($data['success']);
        self::assertStringContainsString($expectedMessage, $data['message']);
        self::assertFalse($this->mappingRepository->exists('Invalid'));
    }

    #[Test]
    public function passwordCanContainColons(): void
    {
        $this
            ->getConnectionPool()
            ->getConnectionForTable('be_users')
            ->update(
                'be_users',
                [
                    'password' => $this
                        ->get(PasswordHashFactory::class)
                        ->getDefaultHashInstance('BE')
                        ->getHashedPassword('Pass:word:'),
                ],
                ['uid' => 1]
            );

        $response = $this->sendRequest('authenticate', 'Basic ' . base64_encode('admin:Pass:word:'));

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        $response = $this->sendRequest('authenticate', 'Basic ' . base64_encode('admin:Pass'));

        self::assertSame(401, $response->getStatusCode());
    }

    #[Test]
    public function unexpectedErrorIsNotRevealed(): void
    {
        $response = $this->executeFrontendSubRequest(
            $this
                ->createRequest('tt_content/Invalid', self::AUTHORIZATION, '{"data":{"pid":"RootPage"}}')
                ->withHeader('Interest-Test-Exception', 'Internal secret')
        );

        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('secret', (string)$response->getBody());
        self::assertStringContainsString('TYPO3 log', (string)$response->getBody());
    }

    protected function sendRequest(string $url, string $authorization, string $body = ''): ResponseInterface
    {
        return $this->executeFrontendSubRequest($this->createRequest($url, $authorization, $body));
    }

    protected function createRequest(string $url, string $authorization, string $body): InternalRequest
    {
        return (new InternalRequest('http://localhost/rest/' . $url))
            ->withMethod('POST')
            ->withHeader('Authorization', $authorization)
            ->withBody((new StreamFactory())->createStream($body));
    }
}
