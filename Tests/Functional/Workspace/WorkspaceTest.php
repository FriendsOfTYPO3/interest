<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Workspace;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AccessRestrictedException;
use FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler\AbstractRecordRequestHandlerTestCase;
use FriendsOfTYPO3\Interest\Workspace\WorkspaceSwitcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * The tests are skipped if typo3/cms-workspaces is not installed. The requirement is an attribute, as setUp() and
 * tearDown() fail without the extension.
 */
#[RequiresMethod('TYPO3\CMS\Workspaces\Service\WorkspaceService', 'getCmdArrayForPublishWS')]
class WorkspaceTest extends AbstractRecordRequestHandlerTestCase
{
    private const RECORD = '{"pid":"RootPage","CType":"text","header":"Test"}';

    private const EDITOR_ID = 2;

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->getConnectionPool()->getConnectionForTable('sys_workspace');

        $connection->insert(
            'sys_workspace',
            ['uid' => 1, 'pid' => 0, 'title' => 'Spring', 'tx_interest_identifier' => 'spring']
        );
        $connection->insert(
            'sys_workspace',
            ['uid' => 2, 'pid' => 0, 'title' => 'Editors', 'members' => 'be_users_' . self::EDITOR_ID]
        );
        $connection->insert(
            'sys_workspace',
            ['uid' => 3, 'pid' => 0, 'title' => 'Deleted', 'tx_interest_identifier' => 'gone', 'deleted' => 1]
        );
    }

    protected function tearDown(): void
    {
        putenv('APP_INTEREST_DEFAULT_WORKSPACE');

        parent::tearDown();
    }

    public static function workspaceDataProvider(): array
    {
        $body = '{"data":' . self::RECORD . '}';

        return [
            'identifier in path' => ['tt_content/Record/en/spring', $body, 1],
            'uppercase identifier' => ['tt_content/Record/en/Spring', $body, 1],
            'ID in path' => ['tt_content/Record/en/1', $body, 1],
            'identifier in query string' => ['tt_content/Record?workspace=spring', $body, 1],
            'identifier in body' => ['tt_content/Record', '{"workspace":"spring","data":' . self::RECORD . '}', 1],
            'ID in body' => ['tt_content/Record', '{"workspace":1,"data":' . self::RECORD . '}', 1],
            'identifier in data' => ['tt_content/Record', '{"data":{"en":{"spring":' . self::RECORD . '}}}', 1],
            'live in path' => ['tt_content/Record/en/live', $body, 0],
            'zero in path' => ['tt_content/Record/en/0', $body, 0],
            'no workspace' => ['tt_content/Record', $body, 0],
        ];
    }

    #[Test]
    #[DataProvider('workspaceDataProvider')]
    public function recordIsCreatedInWorkspace(string $url, string $body, int $expectedWorkspaceId): void
    {
        $response = $this->sendRequest($url, $body);

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($expectedWorkspaceId, $this->getWorkspaceIdOfRecord('Record'));
        self::assertSame(0, $this->getWorkspaceIdOfBackendUser(1), 'Workspace of backend user is not changed');
    }

    #[Test]
    public function workspaceSelectedInBackendIsNotUsed(): void
    {
        $this->updateBackendUser(1, ['workspace_id' => 1]);

        $response = $this->sendRequest('tt_content/Record', '{"data":' . self::RECORD . '}');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(0, $this->getWorkspaceIdOfRecord('Record'), 'Record is live');
        self::assertSame(1, $this->getWorkspaceIdOfBackendUser(1), 'Workspace of backend user is not changed');
    }

    #[Test]
    public function defaultWorkspaceIsConfigurable(): void
    {
        putenv('APP_INTEREST_DEFAULT_WORKSPACE=spring');

        $this->sendRequest('tt_content/Default', '{"data":' . self::RECORD . '}');
        $this->sendRequest('tt_content/Live?workspace=live', '{"data":' . self::RECORD . '}');

        self::assertSame(1, $this->getWorkspaceIdOfRecord('Default'), 'Default workspace is used');
        self::assertSame(0, $this->getWorkspaceIdOfRecord('Live'), 'Workspace in request overrides default');

        $this->updateBackendUser(1, ['TSconfig' => 'tx_interest.defaultWorkspace = 2']);

        $this->sendRequest('tt_content/UserDefault', '{"data":' . self::RECORD . '}');

        self::assertSame(2, $this->getWorkspaceIdOfRecord('UserDefault'), 'UserTS overrides default');
    }

    public static function invalidWorkspaceDataProvider(): array
    {
        return [
            'unknown identifier' => ['unknown', ''],
            'unknown ID' => ['99', ''],
            'deleted workspace' => ['gone', ''],
            'negative ID' => ['-1', ''],
            'unknown default workspace' => ['', 'unknown'],
        ];
    }

    #[Test]
    #[DataProvider('invalidWorkspaceDataProvider')]
    public function unknownWorkspaceIsRejected(string $workspace, string $defaultWorkspace): void
    {
        putenv('APP_INTEREST_DEFAULT_WORKSPACE=' . $defaultWorkspace);

        $response = $this->sendRequest(
            'tt_content/Record?workspace=' . $workspace,
            '{"data":' . self::RECORD . '}'
        );

        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(0, $this->countTestRecords(), 'No record is created');
    }

    #[Test]
    public function accessToWorkspaceIsRequired(): void
    {
        $authorization = 'basic ' . base64_encode('editor:password');

        $response = $this->sendRequest(
            'tt_content/Record?workspace=spring',
            '{"data":' . self::RECORD . '}',
            $authorization
        );

        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(0, $this->countTestRecords(), 'No record is created');

        $response = $this->sendRequest(
            'tt_content/Record?workspace=2',
            '{"data":' . self::RECORD . '}',
            $authorization
        );

        self::assertNotSame(403, $response->getStatusCode(), (string)$response->getBody());
    }

    #[Test]
    public function onlyAccessibleWorkspaceIsUsedByDefault(): void
    {
        $this->removeLiveAccessFromEditor();

        $response = $this->createPageAsEditor('Only', 'RootPage');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(2, $this->getWorkspaceIdOfRecord('Only', 'pages'));

        $response = $this->createPageAsEditor('Live', 'RootPage', 'live');

        self::assertSame(403, $response->getStatusCode(), 'Live workspace in request is not replaced');

        $this->getConnectionPool()->getConnectionForTable('sys_workspace')->insert(
            'sys_workspace',
            ['uid' => 4, 'pid' => 0, 'title' => 'Second', 'adminusers' => 'be_groups_1']
        );

        $response = $this->createPageAsEditor('Ambiguous', 'RootPage');

        self::assertSame(403, $response->getStatusCode(), 'There is no default with access to multiple workspaces');

        $this->updateBackendUser(self::EDITOR_ID, ['TSconfig' => 'tx_interest.defaultWorkspace = 4']);

        $response = $this->createPageAsEditor('Configured', 'RootPage');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(4, $this->getWorkspaceIdOfRecord('Configured', 'pages'));
    }

    #[Test]
    public function entryPointsOfWorkspaceAreRespected(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_workspace')->update(
            'sys_workspace',
            ['db_mountpoints' => (string)$this->mappingRepository->get('Dummy15')],
            ['uid' => 2]
        );

        $response = $this->createPageAsEditor('Inside', 'Dummy15', '2');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        $response = $this->createPageAsEditor('Outside', 'Dummy12Page', '2');

        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());

        // The live workspace is not restricted, even if the user has selected the workspace in the backend.
        $this->updateBackendUser(self::EDITOR_ID, ['workspace_id' => 2]);

        $response = $this->createPageAsEditor('OutsideLive', 'Dummy12Page', 'live');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(0, $this->getWorkspaceIdOfRecord('OutsideLive', 'pages'));
        self::assertSame(2, $this->getWorkspaceIdOfBackendUser(self::EDITOR_ID), 'Selected workspace is not changed');
    }

    #[Test]
    public function liveRecordIsUpdatedAndDeletedInWorkspace(): void
    {
        $uid = $this->mappingRepository->get('ContentElement');

        $response = $this->sendRequest(
            'tt_content/ContentElement?workspace=spring',
            '{"data":{"header":"Draft"}}',
            null,
            'PUT'
        );

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('Regular Element #1', $this->getRecord($uid)['header'], 'Live record is not changed');

        $draft = $this->getDraft($uid, 1);

        self::assertSame('Draft', $draft['header']);

        $response = $this->sendRequest('tt_content/ContentElement?workspace=spring', '', null, 'DELETE');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(0, (int)$this->getRecord($uid)['deleted'], 'Live record is not deleted');
        self::assertSame(2, (int)$this->getDraft($uid, 1)['t3ver_state'], 'Record is marked as deleted in workspace');
        self::assertSame($uid, $this->mappingRepository->get('ContentElement'), 'Remote ID is kept');
    }

    #[Test]
    public function remoteIdsAreKeptWhenPublishing(): void
    {
        $this->sendRequest('tt_content/New?workspace=spring', '{"data":' . self::RECORD . '}');
        $this->sendRequest(
            'tt_content/ContentElement?workspace=spring',
            '{"data":{"header":"Draft"}}',
            null,
            'PUT'
        );

        $newUid = $this->mappingRepository->get('New');
        $existingUid = $this->mappingRepository->get('ContentElement');

        $this->logInBackendUser();

        $commands = [
            $newUid => ['version' => ['action' => 'publish', 'swapWith' => $newUid]],
            $existingUid => [
                'version' => ['action' => 'publish', 'swapWith' => $this->getDraft($existingUid, 1)['uid']],
            ],
        ];

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);

        $dataHandler->start([], ['tt_content' => $commands]);
        $dataHandler->process_cmdmap();

        self::assertSame([], $dataHandler->errorLog);

        self::assertSame($newUid, $this->mappingRepository->get('New'));
        self::assertSame(0, $this->getWorkspaceIdOfRecord('New'), 'New record is live');

        self::assertSame($existingUid, $this->mappingRepository->get('ContentElement'));
        self::assertSame('Draft', $this->getRecord($existingUid)['header'], 'Existing record is updated');
    }

    #[Test]
    public function deferredOperationIsExecutedInItsWorkspace(): void
    {
        $this->sendRequest(
            'tt_content/Child?workspace=spring',
            '{"data":{"pid":"LaterPage","CType":"text","header":"Test"}}'
        );

        self::assertFalse($this->mappingRepository->exists('Child'), 'Operation is deferred');

        // The identifier can change before the operation is executed.
        $this
            ->getConnectionPool()
            ->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['tx_interest_identifier' => 'summer'], ['uid' => 1]);

        $this->sendRequest('pages/LaterPage', '{"data":{"pid":"RootPage","title":"Later"}}');

        $this->resetMappingCache();

        self::assertSame(1, $this->getWorkspaceIdOfRecord('Child'));
    }

    #[Test]
    public function previousWorkspaceIsRestored(): void
    {
        $this->setUpBackendUser(1);

        $workspaceId = null;

        try {
            WorkspaceSwitcher::executeInWorkspace(1, static function () use (&$workspaceId) {
                $workspaceId = $GLOBALS['BE_USER']->workspace;

                throw new \RuntimeException('Failed', 1798387205);
            });

            self::fail('Exception is not caught.');
        } catch (\RuntimeException $exception) {
            self::assertSame(1798387205, $exception->getCode());
        }

        self::assertSame(1, $workspaceId, 'Callback is executed in workspace');
        self::assertSame(0, $GLOBALS['BE_USER']->workspace, 'Workspace is restored');

        $this->setUpBackendUser(self::EDITOR_ID);

        $previousWorkspaceId = $GLOBALS['BE_USER']->workspace;

        try {
            WorkspaceSwitcher::executeInWorkspace(1, static fn() => self::fail('Callback is executed.'));
        } catch (AccessRestrictedException) {
            self::assertSame($previousWorkspaceId, $GLOBALS['BE_USER']->workspace, 'Workspace is not changed');
        }
    }

    public static function identifierDataProvider(): array
    {
        return [
            'valid' => ['Autumn-Campaign_2', 'autumn-campaign_2'],
            'spaces are removed' => ['Autumn Campaign', 'autumncampaign'],
            'reserved for live workspace' => ['Live', ''],
            'digits only' => ['12', ''],
            'already used' => ['spring', 'spring0'],
        ];
    }

    #[Test]
    #[DataProvider('identifierDataProvider')]
    public function identifierIsEvaluatedWhenSavingWorkspace(string $identifier, string $expected): void
    {
        $this->logInBackendUser();

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);

        $dataHandler->start(
            ['sys_workspace' => ['NEW1' => ['pid' => 0, 'title' => 'New', 'tx_interest_identifier' => $identifier]]],
            []
        );
        $dataHandler->process_datamap();

        $workspace = $this
            ->getConnectionPool()
            ->getConnectionForTable('sys_workspace')
            ->select(['*'], 'sys_workspace', ['uid' => $dataHandler->substNEWwithIDs['NEW1']])
            ->fetchAssociative();

        self::assertSame($expected, (string)$workspace['tx_interest_identifier']);
    }

    protected function sendRequest(
        string $url,
        string $body,
        ?string $authorizationValue = null,
        string $method = 'POST'
    ): ResponseInterface {
        $authorizationValue ??= self::requestAuthenticationDataProvider()['admin user with bearer token'][1];

        return $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/' . $url))
                ->withMethod($method)
                ->withHeader('Authorization', $authorizationValue)
                ->withBody((new StreamFactory())->createStream($body))
        );
    }

    protected function createPageAsEditor(string $remoteId, string $pid, string $workspace = ''): ResponseInterface
    {
        return $this->sendRequest(
            'pages/' . $remoteId . '?workspace=' . $workspace,
            '{"data":{"pid":"' . $pid . '","title":"' . $remoteId . '"}}',
            'basic ' . base64_encode('editor:password')
        );
    }

    protected function removeLiveAccessFromEditor(): void
    {
        $this->updateBackendUser(self::EDITOR_ID, ['workspace_perms' => 0]);

        $this->getConnectionPool()->getConnectionForTable('be_groups')->update(
            'be_groups',
            ['workspace_perms' => 0],
            ['uid' => 1]
        );
    }

    protected function logInBackendUser(): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences(
            $this->setUpBackendUser(1)
        );
    }

    protected function resetMappingCache(): void
    {
        (new \ReflectionProperty($this->mappingRepository, 'remoteToLocalIdCache'))->setValue(null, []);
    }

    protected function updateBackendUser(int $uid, array $fields): void
    {
        $this->getConnectionPool()->getConnectionForTable('be_users')->update('be_users', $fields, ['uid' => $uid]);
    }

    protected function getWorkspaceIdOfBackendUser(int $uid): int
    {
        return (int)$this
            ->getConnectionPool()
            ->getConnectionForTable('be_users')
            ->select(['workspace_id'], 'be_users', ['uid' => $uid])
            ->fetchOne();
    }

    protected function getWorkspaceIdOfRecord(string $remoteId, string $table = 'tt_content'): int
    {
        $uid = $this->mappingRepository->get($remoteId);

        self::assertGreaterThan(0, $uid, 'Remote ID "' . $remoteId . '" is mapped to a record');

        return (int)$this->getRecord($uid, $table)['t3ver_wsid'];
    }

    protected function getRecord(int $uid, string $table = 'tt_content'): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);

        // New pages are hidden.
        $queryBuilder->getRestrictions()->removeAll();

        $record = $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $uid))
            ->executeQuery()
            ->fetchAssociative();

        self::assertIsArray($record, 'Record exists');

        return $record;
    }

    protected function getDraft(int $liveUid, int $workspaceId): array
    {
        $draft = $this
            ->getConnectionPool()
            ->getConnectionForTable('tt_content')
            ->select(['*'], 'tt_content', ['t3ver_oid' => $liveUid, 't3ver_wsid' => $workspaceId])
            ->fetchAssociative();

        self::assertIsArray($draft, 'Draft exists');

        return $draft;
    }

    protected function countTestRecords(): int
    {
        return $this
            ->getConnectionPool()
            ->getConnectionForTable('tt_content')
            ->count('*', 'tt_content', ['header' => 'Test']);
    }
}
