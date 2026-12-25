<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

class DeleteRequestHandlerTest extends AbstractRecordRequestHandlerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The repository caches remote IDs in static properties, but the database is reset for each test.
        foreach (['remoteToLocalIdCache', 'remoteIdToTableCache', 'unmappedMetaDataEntries'] as $propertyName) {
            (new \ReflectionProperty(RemoteIdMappingRepository::class, $propertyName))->setValue(null, []);
        }
    }

    #[Test]
    #[DataProvider('requestAuthenticationDataProvider')]
    public function deleteRequestDeletesRecord(string $remoteId, string $authorizationValue): void
    {
        $pageUid = $this->mappingRepository->get('Dummy1234Page');

        self::assertGreaterThan(0, $pageUid, 'Page exists before request');

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/pages/Dummy1234Page'))
                ->withMethod('DELETE')
                ->withHeader('Authorization', $authorizationValue)
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue(json_decode((string)$response->getBody(), true)['success'] ?? null, 'Response is successful');

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();

        $deleted = $queryBuilder
            ->select('deleted')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid)))
            ->executeQuery()
            ->fetchOne();

        self::assertSame(1, (int)$deleted, 'Page is deleted');
        self::assertFalse($this->mappingRepository->exists('Dummy1234Page'), 'Remote ID is removed');
    }

    #[Test]
    #[DataProvider('requestAuthenticationDataProvider')]
    public function deleteRequestForMissingRemoteIdReturnsNotFound(string $remoteId, string $authorizationValue): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/pages/MissingPage'))
                ->withMethod('DELETE')
                ->withHeader('Authorization', $authorizationValue)
        );

        self::assertSame(404, $response->getStatusCode());
        self::assertFalse(
            json_decode((string)$response->getBody(), true)['success'] ?? null,
            'Response is not successful'
        );
    }
}
