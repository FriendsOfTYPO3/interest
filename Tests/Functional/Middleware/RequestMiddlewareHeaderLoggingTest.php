<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class RequestMiddlewareHeaderLoggingTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'interest' => [
                'entryPoint' => 'rest',
                'tokenLifetime' => '86400',
                'handleExistingFile' => 'cancel',
                'handleEmptyFile' => '0',
                // Log in headers only.
                'log' => '1',
                'logMs' => '0',
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendUsers.csv');
    }

    #[Test]
    public function executionTimeHeaderIsAddedToResponse(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/authenticate'))
                ->withMethod('POST')
                ->withHeader('Authorization', 'basic ' . base64_encode('admin:password'))
        );

        self::assertSame(200, $response->getStatusCode(), 'Authentication is successful');
        self::assertMatchesRegularExpression(
            '/^\d+$/',
            $response->getHeaderLine('x-typo3-interest-ms'),
            'Response contains execution time in milliseconds'
        );
    }
}
