<?php

declare(strict_types=1);

namespace Pixelant\Interest\Tests\Functional\RequestHandler;

use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

trait CreateRequestTestTrait
{
    /**
     * @test
     * @dataProvider requestAuthenticationDataProvider
     */
    public function requestWithAuthentication(string $remoteId, string $authorizationValue): void
    {
        $request = (new InternalRequest('http://localhost/rest/pages/' . $remoteId))
            ->withMethod(self::REQUEST_METHOD)
            ->withHeader('Authorization', $authorizationValue)
            ->withBody((new StreamFactory())->createStream(
                '{"data":{"title":"Test Name ' . $remoteId . '","pid":"Dummy1234Page"}}'
            ));

        $response = $this->executeFrontendSubRequest($request);

        self::assertEquals(200, $response->getStatusCode());

        $responseData = $this->getResponseData($response);

        self::assertIsBool(
            $responseData['success'],
            'Response contains boolean success property'
        );
        self::assertTrue(
            $responseData['success'],
            'Response contains boolean success property with value true'
        );
        self::assertIsString(
            $responseData['message'],
            'Response contains message property with string value'
        );
        self::assertNotEmpty(
            $responseData['message'],
            'Response contains message property with non-empty string value'
        );

        $createdPageUid = $this->mappingRepository->get($remoteId);

        self::assertGreaterThan(
            0,
            $createdPageUid,
            'Remote ID "' . $remoteId . '" has UID greater than zero'
        );

        $databaseRow = $this
            ->getConnectionPool()
            ->getConnectionForTable('pages')
            ->executeQuery('SELECT * FROM pages WHERE uid = ' . $createdPageUid)
            ->fetchAssociative();

        self::assertIsArray(
            $databaseRow,
            'Database row for remote ID "' . $remoteId . '" exists'
        );
        self::assertEquals(
            'Test Name ' . $remoteId,
            $databaseRow['title'],
            'Database row for remote ID "' . $remoteId . '" has correct title'
        );
    }
}
