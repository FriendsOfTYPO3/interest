<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class RequestMiddlewareTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    /**
     * The logCredentials setting is missing, as it is when updating from a version without it.
     */
    private const EXTENSION_CONFIGURATION = [
        'entryPoint' => 'rest',
        'tokenLifetime' => '86400',
        'handleExistingFile' => 'cancel',
        'handleEmptyFile' => '0',
        // Log in headers and database.
        'log' => '3',
        'logMs' => '0',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendUsers.csv');

        $this->setExtensionConfiguration(self::EXTENSION_CONFIGURATION);
    }

    public static function authorizationHeaderDataProvider(): array
    {
        return [
            'basic authentication' => [
                'basic',
                base64_encode('admin:password'),
            ],
            'bearer token' => [
                'Bearer',
                '0123456789abcdef0123456789abcdef',
            ],
        ];
    }

    #[Test]
    #[DataProvider('authorizationHeaderDataProvider')]
    public function credentialsInAuthorizationHeaderAreNotLogged(string $scheme, string $credentials): void
    {
        $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/authenticate'))
                ->withMethod('POST')
                ->withHeader('Authorization', $scheme . ' ' . $credentials)
        );

        $requestHeaders = $this->getLogEntry()['request_headers'];

        self::assertStringNotContainsString($credentials, $requestHeaders, 'Credentials are not logged');
        self::assertStringContainsString($scheme . ' [redacted]', $requestHeaders, 'Scheme is logged');
    }

    public static function logDaysDataProvider(): array
    {
        return [
            'entries are kept' => ['0', [40, 20, 0]],
            'old entries are deleted' => ['30', [20, 0]],
        ];
    }

    #[Test]
    #[DataProvider('logDaysDataProvider')]
    public function oldLogEntriesAreDeleted(string $logDays, array $expectedAges): void
    {
        $this->setExtensionConfiguration(['logDays' => $logDays] + self::EXTENSION_CONFIGURATION);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_interest_log');

        foreach ([40, 20] as $age) {
            $connection->insert(
                'tx_interest_log',
                [
                    'timestamp' => time() - $age * 86400,
                    'uri' => '',
                    'request_headers' => '',
                    'request_body' => '',
                    'response_headers' => '',
                    'response_body' => '',
                ]
            );
        }

        $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/authenticate'))->withMethod('POST')
        );

        $timestamps = $connection
            ->select(['timestamp'], 'tx_interest_log', [], [], ['timestamp' => 'ASC'])
            ->fetchFirstColumn();

        self::assertSame(
            $expectedAges,
            array_map(static fn($timestamp): int => (int)round((time() - (int)$timestamp) / 86400), $timestamps)
        );
    }

    #[Test]
    public function tokenInAuthenticationResponseIsNotLogged(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/authenticate'))
                ->withMethod('POST')
                ->withHeader('Authorization', 'basic ' . base64_encode('admin:password'))
        );

        self::assertSame(200, $response->getStatusCode(), 'Authentication is successful');

        $token = json_decode((string)$response->getBody(), true)['token'] ?? '';

        self::assertNotSame('', $token, 'Response contains token');

        $responseBody = json_decode($this->getLogEntry()['response_body'], true);

        self::assertSame('[redacted]', $responseBody['token'] ?? null, 'Token is not logged');
        self::assertTrue($responseBody['success'] ?? null, 'Rest of response body is logged');
    }

    #[Test]
    #[DataProvider('authorizationHeaderDataProvider')]
    public function credentialsInAuthorizationHeaderAreLoggedIfEnabled(string $scheme, string $credentials): void
    {
        $this->setExtensionConfiguration(['logCredentials' => '1'] + self::EXTENSION_CONFIGURATION);

        $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/authenticate'))
                ->withMethod('POST')
                ->withHeader('Authorization', $scheme . ' ' . $credentials)
        );

        $requestHeaders = json_decode($this->getLogEntry()['request_headers'], true);

        self::assertContains(
            [$scheme . ' ' . $credentials],
            $requestHeaders,
            'Authorization header is logged unchanged'
        );
    }

    #[Test]
    public function tokenInAuthenticationResponseIsLoggedIfEnabled(): void
    {
        $this->setExtensionConfiguration(['logCredentials' => '1'] + self::EXTENSION_CONFIGURATION);

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/authenticate'))
                ->withMethod('POST')
                ->withHeader('Authorization', 'basic ' . base64_encode('admin:password'))
        );

        self::assertSame(200, $response->getStatusCode(), 'Authentication is successful');
        self::assertSame(
            (string)$response->getBody(),
            $this->getLogEntry()['response_body'],
            'Response body is logged unchanged'
        );
    }

    /**
     * @param array<string, string> $configuration
     */
    protected function setExtensionConfiguration(array $configuration): void
    {
        GeneralUtility::makeInstance(ExtensionConfiguration::class)->set('interest', $configuration);
    }

    /**
     * Returns the only entry in the request log.
     *
     * @return array<string, mixed>
     */
    protected function getLogEntry(): array
    {
        $logEntries = $this->getConnectionPool()
            ->getConnectionForTable('tx_interest_log')
            ->select(['*'], 'tx_interest_log')
            ->fetchAllAssociative();

        self::assertCount(1, $logEntries, 'Request is logged');

        return $logEntries[0];
    }
}
