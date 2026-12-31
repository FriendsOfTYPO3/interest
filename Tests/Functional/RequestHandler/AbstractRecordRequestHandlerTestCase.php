<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\TokenRepository;
use FriendsOfTYPO3\Interest\Tests\Functional\SiteBasedTestTrait;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

abstract class AbstractRecordRequestHandlerTestCase extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    private const BEARER_TOKEN = '0123456789abcdef0123456789abcdef';

    protected const LANGUAGE_PRESETS = [
        'en' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8'],
        'de' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF-8'],
        'es' => ['id' => 2, 'title' => 'Spanish', 'locale' => 'es_ES.UTF-8'],
        'fr' => ['id' => 3, 'title' => 'French', 'locale' => 'fr_FR.UTF-8'],
    ];

    protected RemoteIdMappingRepository $mappingRepository;

    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->mappingRepository = new RemoteIdMappingRepository();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendGroups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Records.csv');

        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('en', '/'),
                $this->buildLanguageConfiguration('de', '/de/'),
            ]
        );

        $this
            ->getConnectionPool()
            ->getConnectionForTable('tx_interest_api_token')
            ->insert(
                TokenRepository::TABLE_NAME,
                ['be_user' => 1, 'token' => TokenRepository::hashToken(self::BEARER_TOKEN)]
            );
    }

    public static function requestAuthenticationDataProvider(): array
    {
        return [
            'admin user with bearer token' => [
                'testPage1',
                'Bearer ' . self::BEARER_TOKEN,
            ],
            'admin user with password' => [
                'testPage2',
                'basic ' . base64_encode('admin:password'),
            ],
            'editor user with password' => [
                'testPage3',
                'basic ' . base64_encode('editor:password'),
            ],
        ];
    }

    /**
     * @param string $method
     * @param string $url Relative to the entry point.
     * @param array $data
     * @param int $expectedStatusCode
     * @param array<string, string> $headers
     * @return array The decoded response.
     */
    protected function sendJsonRequest(
        string $method,
        string $url,
        array $data = [],
        int $expectedStatusCode = 200,
        array $headers = []
    ): array {
        $request = (new InternalRequest('http://localhost/rest/' . $url))
            ->withMethod($method)
            ->withHeader('Authorization', 'basic ' . base64_encode('admin:password'))
            ->withBody((new StreamFactory())->createStream((string)json_encode(['data' => $data])));

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $response = $this->executeFrontendSubRequest($request);

        self::assertSame($expectedStatusCode, $response->getStatusCode(), (string)$response->getBody());

        return json_decode((string)$response->getBody(), true);
    }
}
