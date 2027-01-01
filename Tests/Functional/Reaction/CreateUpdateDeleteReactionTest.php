<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Reaction;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Reaction\CreateUpdateDeleteReaction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Reactions\Model\ReactionInstruction;
use TYPO3\CMS\Reactions\Reaction\ReactionInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The tests are skipped if typo3/cms-reactions is not installed. The requirement is an attribute, as setUp() and
 * tearDown() fail without the extension.
 */
#[RequiresMethod(ReactionInterface::class, 'react')]
class CreateUpdateDeleteReactionTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['reactions'];

    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Records.csv');

        $this->setUpBackendUser(1);
    }

    #[Test]
    public function recordIsCreatedUpdatedAndDeleted(): void
    {
        $identifier = ['table' => 'pages', 'remoteId' => 'ReactionPage'];

        $response = $this->react(
            ['method' => 'POST', 'data' => ['pid' => 'RootPage', 'title' => 'Created']] + $identifier
        );

        self::assertSame(200, $response->getStatusCode(), 'Record is created');
        self::assertSame('Created', $this->getPageTitle('ReactionPage'));

        $response = $this->react(['method' => 'PUT', 'data' => ['title' => 'Updated']] + $identifier);

        self::assertSame(200, $response->getStatusCode(), 'Record is updated');
        self::assertSame('Updated', $this->getPageTitle('ReactionPage'));

        $response = $this->react(['method' => 'DELETE'] + $identifier);

        self::assertSame(200, $response->getStatusCode(), 'Record is deleted');
        self::assertFalse(
            GeneralUtility::makeInstance(RemoteIdMappingRepository::class)->exists('ReactionPage'),
            'Remote ID is removed'
        );
    }

    #[Test]
    public function dryRunDoesNotCreateRecord(): void
    {
        $response = $this->react([
            'method' => 'POST',
            'table' => 'pages',
            'remoteId' => 'ReactionPage',
            'data' => ['pid' => 'RootPage', 'title' => 'Dry'],
            'dryRun' => true,
        ]);

        self::assertSame('create', json_decode((string)$response->getBody(), true)['operation']);
        self::assertFalse(GeneralUtility::makeInstance(RemoteIdMappingRepository::class)->exists('ReactionPage'));
    }

    public static function failingOperationDataProvider(): array
    {
        return [
            'create existing record' => [
                ['method' => 'POST', 'table' => 'pages', 'remoteId' => 'RootPage', 'data' => ['title' => 'Root']],
                409,
            ],
            'create record in unsupported workspace' => [
                [
                    'method' => 'POST',
                    'table' => 'pages',
                    'remoteId' => 'WorkspacePage',
                    'workspace' => 'draft',
                    'data' => ['pid' => 'RootPage', 'title' => 'Draft'],
                ],
                400,
            ],
            'update missing record' => [
                ['method' => 'PUT', 'table' => 'pages', 'remoteId' => 'MissingPage', 'data' => ['title' => 'Missing']],
                404,
            ],
            'delete missing record' => [
                ['method' => 'DELETE', 'table' => 'pages', 'remoteId' => 'MissingPage'],
                404,
            ],
        ];
    }

    #[Test]
    #[DataProvider('failingOperationDataProvider')]
    public function failingOperationReturnsJsonErrorResponse(array $payload, int $expectedStatusCode): void
    {
        $response = $this->react($payload);

        self::assertSame($expectedStatusCode, $response->getStatusCode());

        $responseBody = json_decode((string)$response->getBody(), true);

        self::assertFalse($responseBody['success'] ?? null, 'Response is not successful');
        self::assertNotSame('', $responseBody['message'] ?? '', 'Response contains message');
    }

    #[Test]
    public function unsupportedMethodIsNotAllowed(): void
    {
        $response = $this->react(['method' => 'GET', 'table' => 'pages', 'remoteId' => 'RootPage']);

        self::assertSame(405, $response->getStatusCode());
    }

    protected function react(array $payload): ResponseInterface
    {
        return $this->get(CreateUpdateDeleteReaction::class)->react(
            new ServerRequest('http://localhost/typo3/reaction/interest', 'POST'),
            $payload,
            new ReactionInstruction(['uid' => 1, 'reaction_type' => CreateUpdateDeleteReaction::getType()])
        );
    }

    protected function getPageTitle(string $remoteId): string
    {
        $uid = GeneralUtility::makeInstance(RemoteIdMappingRepository::class)->get($remoteId);

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('pages');

        $queryBuilder->getRestrictions()->removeAll();

        return (string)$queryBuilder
            ->select('title')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid)))
            ->executeQuery()
            ->fetchOne();
    }
}
