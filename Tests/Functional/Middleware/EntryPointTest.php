<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Middleware;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests that the environment variable overrides the entry point in the extension configuration, which is "rest".
 */
class EntryPointTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Records.csv');

        // Not the same length as "rest".
        putenv('APP_INTEREST_ENTRY_POINT=interestapi');
    }

    protected function tearDown(): void
    {
        putenv('APP_INTEREST_ENTRY_POINT');

        parent::tearDown();
    }

    #[Test]
    public function requestsToEntryPointFromEnvironmentVariableAreRouted(): void
    {
        $authorization = 'basic ' . base64_encode('admin:password');

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/interestapi/authenticate'))
                ->withMethod('POST')
                ->withHeader('Authorization', $authorization)
        );

        self::assertSame(200, $response->getStatusCode(), 'Authentication is successful');
        self::assertNotSame('', json_decode((string)$response->getBody(), true)['token'] ?? '', 'Token is returned');

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/interestapi/pages/EntryPointPage'))
                ->withMethod('POST')
                ->withHeader('Authorization', $authorization)
                ->withBody((new StreamFactory())->createStream('{"data":{"title":"Test","pid":"RootPage"}}'))
        );

        self::assertSame(200, $response->getStatusCode(), 'Record is created');
        self::assertSame(
            'pages',
            GeneralUtility::makeInstance(RemoteIdMappingRepository::class)->table('EntryPointPage'),
            'Record is created in the table in the URL'
        );
    }
}
