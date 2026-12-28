<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Workspace;

use FriendsOfTYPO3\Interest\Command\PendingRelationsCommandController;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\StopRecordOperationException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\IdentityConflictException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\NotFoundException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Tests\Functional\ResetStaticCachesTrait;
use FriendsOfTYPO3\Interest\Tests\Functional\SiteBasedTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests that a workspace consists of the live records and its own drafts.
 *
 * The tests are skipped if typo3/cms-workspaces is not installed. The requirement is an attribute, as setUp() and
 * tearDown() fail without the extension.
 */
#[RequiresMethod('TYPO3\CMS\Workspaces\Service\WorkspaceService', 'getCmdArrayForPublishWS')]
class WorkspaceRelationTest extends FunctionalTestCase
{
    use ResetStaticCachesTrait;
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'en' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8'],
    ];

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = [
        'friendsoftypo3/interest',
        __DIR__ . '/../Fixtures/Extensions/interest_test',
    ];

    protected RemoteIdMappingRepository $mappingRepository;

    protected function setUp(): void
    {
        $this->resetStaticCaches();

        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Records.csv');

        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, '/'),
            [$this->buildDefaultLanguageConfiguration('en', '/')]
        );

        $connection = $this->getConnectionPool()->getConnectionForTable('sys_workspace');

        $connection->insert('sys_workspace', ['uid' => 1, 'pid' => 0, 'title' => 'First']);
        $connection->insert('sys_workspace', ['uid' => 2, 'pid' => 0, 'title' => 'Second']);

        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences(
            $this->setUpBackendUser(1)
        );

        $this->mappingRepository = new RemoteIdMappingRepository();
    }

    #[Test]
    public function relationsInDraftAreKeptWhenResolvingPendingRelation(): void
    {
        $first = $this->createContent('First');
        $second = $this->createContent('Second');

        $this->update(0, 'tt_content', 'ContentElement', ['CType' => 'shortcut', 'records' => ['First']]);
        $this->update(1, 'tt_content', 'ContentElement', ['records' => ['Second', 'Later']]);

        $later = $this->createContent('Later', 1);

        self::assertSame($second . ',' . $later, $this->getDraftOf('ContentElement')['records']);
        self::assertSame((string)$first, $this->getLive('ContentElement')['records']);
    }

    #[Test]
    public function pendingRelationInDraftIsNotAddedToLiveRecord(): void
    {
        $this->update(0, 'tt_content', 'ContentElement', ['CType' => 'shortcut', 'records' => ['ContentElement2']]);
        $this->update(1, 'tt_content', 'ContentElement', ['records' => ['ContentElement2', 'Later']]);

        $later = $this->createContent('Later');

        self::assertSame('296', $this->getLive('ContentElement')['records'], 'Live record is not changed');
        self::assertSame('296,' . $later, $this->getDraftOf('ContentElement')['records'], 'Draft is changed');
        self::assertSame([], $this->getPendingRelations());
    }

    #[Test]
    public function relationFromLiveRecordToDraftIsAddedWhenPublishing(): void
    {
        $this->update(0, 'tt_content', 'ContentElement', ['CType' => 'shortcut', 'records' => ['Before', 'After']]);

        $before = $this->createContent('Before', 1);

        $this->createContent('After', 1);

        $this->update(0, 'tt_content', 'ContentElement2', ['CType' => 'shortcut', 'records' => ['Before']]);

        self::assertSame('', (string)$this->getLive('ContentElement')['records'], 'Live record is not changed');
        self::assertNull($this->findDraftOf('ContentElement'), 'No draft of the live record is created');
        self::assertSame('', (string)$this->getLive('ContentElement2')['records'], 'New relation is pending');

        $this->publish('Before');

        self::assertSame((string)$before, $this->getLive('ContentElement')['records']);
        self::assertSame((string)$before, $this->getLive('ContentElement2')['records']);
        self::assertSame([['After', 0]], $this->getPendingRelations());
    }

    #[Test]
    public function pendingRelationsOfDraftReplaceThoseOfLiveRecordWhenPublishing(): void
    {
        $this->update(0, 'tt_content', 'ContentElement', ['CType' => 'shortcut', 'records' => ['Old']]);
        $this->update(1, 'tt_content', 'ContentElement', ['records' => ['New']]);

        self::assertEqualsCanonicalizing([['Old', 0], ['New', 1]], $this->getPendingRelations());

        $this->publish('ContentElement');

        self::assertSame([['New', 0]], $this->getPendingRelations());

        $new = $this->createContent('New');

        self::assertSame((string)$new, $this->getLive('ContentElement')['records']);
    }

    #[Test]
    public function pendingRelationOfDiscardedDraftIsIgnored(): void
    {
        $this->update(1, 'tt_content', 'ContentElement', ['CType' => 'shortcut', 'records' => ['Later']]);

        $this->discard('ContentElement');

        $this->createContent('Later');

        self::assertNull($this->findDraftOf('ContentElement'));
        self::assertSame('', (string)$this->getLive('ContentElement')['records']);
        self::assertSame([], $this->getPendingRelations());
    }

    #[Test]
    public function commandOnlyResolvesRelationsToVisibleRecords(): void
    {
        $this->update(0, 'tt_content', 'ContentElement', ['CType' => 'shortcut', 'records' => ['Draft']]);

        $this->createContent('Draft', 1);

        $command = new PendingRelationsCommandController('interest:pendingrelations');

        $command->setApplication(new Application());

        $commandTester = new CommandTester($command);

        self::assertSame(0, $commandTester->execute(['--resolve' => true]), $commandTester->getDisplay());
        self::assertMatchesRegularExpression('/TOTAL\s+\|\s+1\s+\|\s+0\s/', $commandTester->getDisplay());
        self::assertSame([['Draft', 0]], $this->getPendingRelations());
    }

    #[Test]
    public function liveOperationIsExecutedAfterSameOperationInWorkspace(): void
    {
        $this->update(1, 'tt_content', 'ContentElement', ['header' => 'Same']);
        $this->update(0, 'tt_content', 'ContentElement', ['header' => 'Same']);

        self::assertSame('Same', $this->getLive('ContentElement')['header']);

        $this->expectException(StopRecordOperationException::class);

        $this->update(0, 'tt_content', 'ContentElement', ['header' => 'Same']);
    }

    #[Test]
    public function draftCanBeChangedBackToLiveData(): void
    {
        $this->update(0, 'tt_content', 'ContentElement', ['header' => 'Original']);
        $this->update(1, 'tt_content', 'ContentElement', ['header' => 'Draft']);
        $this->update(1, 'tt_content', 'ContentElement', ['header' => 'Original']);

        self::assertSame('Original', $this->getDraftOf('ContentElement')['header']);
    }

    #[Test]
    public function draftIsCreatedAgainAfterDiscarding(): void
    {
        $this->update(1, 'tt_content', 'ContentElement', ['header' => 'Draft']);

        $this->discard('ContentElement');

        self::assertNull($this->findDraftOf('ContentElement'));

        $this->update(1, 'tt_content', 'ContentElement', ['header' => 'Draft']);

        self::assertSame('Draft', $this->getDraftOf('ContentElement')['header']);
    }

    #[Test]
    public function liveRecordIsCorrectedAfterPublishingOutdatedDraft(): void
    {
        $this->update(0, 'tt_content', 'ContentElement', ['subheader' => 'Old']);
        $this->update(1, 'tt_content', 'ContentElement', ['header' => 'Draft']);
        $this->update(0, 'tt_content', 'ContentElement', ['subheader' => 'New']);

        $this->publish('ContentElement');

        self::assertSame('Old', $this->getLive('ContentElement')['subheader'], 'Overwritten by the draft');

        $this->update(0, 'tt_content', 'ContentElement', ['subheader' => 'New']);

        self::assertSame('New', $this->getLive('ContentElement')['subheader']);
    }

    public static function otherWorkspaceDataProvider(): array
    {
        return [
            'live' => [0],
            'other workspace' => [2],
        ];
    }

    #[Test]
    #[DataProvider('otherWorkspaceDataProvider')]
    public function draftIsNotVisibleInOtherWorkspaces(int $workspaceId): void
    {
        $uid = $this->createContent('Draft', 1);

        $this->assertThrows(
            NotFoundException::class,
            fn() => $this->update($workspaceId, 'tt_content', 'Draft', ['header' => 'Changed'])
        );

        $this->assertThrows(
            NotFoundException::class,
            fn() => $this->delete($workspaceId, 'tt_content', 'Draft')
        );

        $exception = $this->assertThrows(
            IdentityConflictException::class,
            fn() => $this->createContent('Draft', $workspaceId)
        );

        self::assertStringContainsString('another workspace', $exception->getMessage());

        self::assertSame('Draft', $this->getRow('tt_content', $uid)['header']);
        self::assertCount(1, $this->getRows('tt_content', ['t3ver_wsid' => 1]));
        self::assertCount(0, $this->getRows('tt_content', ['t3ver_wsid' => 2]));
    }

    #[Test]
    public function recordDeletedInWorkspaceCanBeCreatedAgain(): void
    {
        $this->delete(1, 'tt_content', 'ContentElement');

        $this->assertThrows(
            NotFoundException::class,
            fn() => $this->update(1, 'tt_content', 'ContentElement', ['header' => 'Changed'])
        );

        $this->assertThrows(
            NotFoundException::class,
            fn() => $this->delete(1, 'tt_content', 'ContentElement')
        );

        self::assertSame(2, (int)$this->getDraftOf('ContentElement')['t3ver_state'], 'Record stays deleted');

        $this->createContent('ContentElement', 1);

        $draft = $this->getDraftOf('ContentElement');

        self::assertSame(0, (int)$draft['t3ver_state'], 'Record is no longer deleted');
        self::assertSame('ContentElement', $draft['header']);
        self::assertSame('Regular Element #1', $this->getLive('ContentElement')['header']);

        $this->expectException(IdentityConflictException::class);

        $this->createContent('ContentElement', 1);
    }

    #[Test]
    public function remoteIdIsRemovedWhenDeletionIsPublished(): void
    {
        $this->delete(1, 'tt_content', 'ContentElement');

        self::assertTrue($this->mappingRepository->exists('ContentElement'));

        $this->publish('ContentElement');

        $this->resetMappingCache();

        self::assertFalse($this->mappingRepository->exists('ContentElement'));
    }

    #[Test]
    public function inlineRecordsStayRemovedInDraft(): void
    {
        $this->createImages('Stay', ['StayA', 'StayB']);

        $this->update(1, 'tt_content', 'ContentElement', ['image' => ['StayA']]);

        self::assertSame(['StayA'], $this->getVisibleImages(['StayA', 'StayB'], 1));

        // Repeated with another change, as the source always sends the full record.
        $this->update(1, 'tt_content', 'ContentElement', ['image' => ['StayA'], 'header' => 'Changed']);

        self::assertSame(['StayA'], $this->getVisibleImages(['StayA', 'StayB'], 1));
        self::assertSame(['StayA', 'StayB'], $this->getVisibleImages(['StayA', 'StayB'], 0));
        self::assertSame(1, (int)$this->getDraftOf('ContentElement')['image']);
        self::assertSame(2, (int)$this->getLive('ContentElement')['image']);
    }

    #[Test]
    public function deletingInlineRecordInWorkspaceDoesNotChangeLiveParent(): void
    {
        $this->createImages('Count', ['CountA', 'CountB']);

        $this->delete(1, 'sys_file_reference', 'CountA');

        self::assertSame(2, (int)$this->getLive('ContentElement')['image']);
        self::assertSame(['CountB'], $this->getVisibleImages(['CountA', 'CountB'], 1));
    }

    #[Test]
    public function numberOfRelationsInLiveRecordIsNotChangedFromWorkspace(): void
    {
        $this->createChildRecords(['ChildA', 'ChildB']);

        $this->delete(1, 'tt_content', 'ChildA');

        self::assertNull($this->findDraftOf('ContentElement'));
        self::assertSame(2, (int)$this->getLive('ContentElement')['tx_interesttest_children']);

        $this->delete(0, 'tt_content', 'ChildB');

        self::assertSame(1, (int)$this->getLive('ContentElement')['tx_interesttest_children']);
    }

    #[Test]
    public function numberOfRelationsInDraftIsUpdated(): void
    {
        $this->createChildRecords(['ChildA', 'ChildB', 'ChildC']);

        $this->update(1, 'tt_content', 'ContentElement', ['header' => 'Draft']);

        foreach (['ChildA' => 2, 'ChildB' => 1] as $remoteId => $expectedCount) {
            $this->delete(1, 'tt_content', $remoteId);

            self::assertSame($expectedCount, (int)$this->getDraftOf('ContentElement')['tx_interesttest_children']);
        }

        self::assertSame(3, (int)$this->getLive('ContentElement')['tx_interesttest_children']);
    }

    #[Test]
    public function creatingInlineRecordInWorkspaceDoesNotChangeLiveParent(): void
    {
        $this->createImages('Add', ['AddA']);

        $this->create(1, 'sys_file_reference', 'AddB', [
            'pid' => 'RootPage',
            'uid_local' => 'Add',
            'uid_foreign' => 'ContentElement',
            'tablenames' => 'tt_content',
            'fieldname' => 'image',
        ]);

        self::assertSame(1, (int)$this->getLive('ContentElement')['image']);
        self::assertSame(['AddA', 'AddB'], $this->getVisibleImages(['AddA', 'AddB'], 1));
        self::assertSame(['AddA'], $this->getVisibleImages(['AddA', 'AddB'], 0));
    }

    #[Test]
    public function manyToManyRelationsInDraftAreSeparate(): void
    {
        $a = $this->create(0, 'sys_category', 'A', ['pid' => 'RootPage', 'title' => 'A']);
        $b = $this->create(0, 'sys_category', 'B', ['pid' => 'RootPage', 'title' => 'B']);

        $this->update(0, 'tt_content', 'ContentElement', ['categories' => ['A']]);
        $this->update(1, 'tt_content', 'ContentElement', ['categories' => ['B', 'C']]);

        $draftUid = (int)$this->getDraftOf('ContentElement')['uid'];
        $liveUid = $this->mappingRepository->get('ContentElement');

        self::assertSame([$a], $this->getCategories($liveUid));
        self::assertSame([$b], $this->getCategories($draftUid));

        $c = $this->create(0, 'sys_category', 'C', ['pid' => 'RootPage', 'title' => 'C']);

        self::assertSame([$a], $this->getCategories($liveUid));
        self::assertSame([$b, $c], $this->getCategories($draftUid), 'Pending relation is added to existing relation');

        $this->publish('ContentElement');

        self::assertSame([$b, $c], $this->getCategories($liveUid));
    }

    #[Test]
    public function orderOfRelationsInDraftIsNotUsedForLiveRecord(): void
    {
        $this->create(0, 'sys_category', 'Category', [
            'pid' => 'RootPage',
            'title' => 'Category',
        ]);

        $this->update(0, 'tt_content', 'ContentElement', ['categories' => ['Category']]);

        $this->mappingRepository->setMetaDataValue(
            'Category',
            'FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\RelationSortingAsMetaData|||W1',
            ['items' => ['ContentElement2', 'ContentElement']]
        );

        $this->update(0, 'tt_content', 'ContentElement', ['categories' => ['Category'], 'header' => 'Changed']);

        self::assertSame([], $this->getCategories($this->mappingRepository->get('ContentElement2')));
    }

    #[Test]
    public function liveRecordOnDraftPageIsCreatedWhenPageIsPublished(): void
    {
        $pageUid = $this->create(1, 'pages', 'DraftPage', ['pid' => 'RootPage', 'title' => 'Draft page']);

        $this->assertThrows(
            StopRecordOperationException::class,
            fn() => $this->createContent('OnDraftPage', 0, 'DraftPage')
        );

        self::assertFalse($this->mappingRepository->exists('OnDraftPage'));

        $this->publish('DraftPage', 'pages');

        $this->resetMappingCache();

        $content = $this->getLive('OnDraftPage');

        self::assertSame($pageUid, (int)$content['pid']);
        self::assertSame(0, (int)$content['t3ver_wsid']);
    }

    #[Test]
    public function deferredOperationForRemovedWorkspaceIsIgnored(): void
    {
        $this->assertThrows(
            StopRecordOperationException::class,
            fn() => $this->createContent('OnLaterPage', 1, 'LaterPage')
        );

        $this
            ->getConnectionPool()
            ->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['deleted' => 1], ['uid' => 1]);

        $this->create(0, 'pages', 'LaterPage', ['pid' => 'RootPage', 'title' => 'Later page']);

        $this->resetMappingCache();

        self::assertTrue($this->mappingRepository->exists('LaterPage'));
        self::assertFalse($this->mappingRepository->exists('OnLaterPage'));
        self::assertSame([], $this->getRows('tx_interest_deferred_operation', []));
    }

    /**
     * The user has access to the live workspace only.
     */
    #[Test]
    public function requestSucceedsIfUserHasNoAccessToWaitingWorkspace(): void
    {
        $this->update(1, 'tt_content', 'ContentElement', ['CType' => 'shortcut', 'records' => ['Later']]);
        $this->update(1, 'tt_content', 'ContentElement2', ['CType' => 'shortcut', 'records' => ['Later']]);

        $this->discard('ContentElement2');

        $this->assertThrows(
            StopRecordOperationException::class,
            fn() => $this->createContent('OnLaterPage', 1, 'LaterPage')
        );

        $connection = $this->getConnectionPool()->getConnectionForTable('be_users');

        $connection->update('be_users', ['admin' => 0, 'workspace_perms' => 1, 'options' => 3], ['uid' => 1]);

        $connection->insert('be_groups', [
            'uid' => 1,
            'pid' => 0,
            'title' => 'Group',
            'tables_modify' => 'pages,tt_content',
            'pagetypes_select' => '1',
            'explicit_allowdeny' => 'tt_content:CType:text',
            'db_mountpoints' => '1',
        ]);

        $connection->update('be_users', ['usergroup' => '1'], ['uid' => 1]);
        $connection->update('pages', ['perms_everybody' => 31], ['uid' => 1]);

        $this->setUpBackendUser(1);

        $this->create(0, 'pages', 'LaterPage', ['pid' => 'RootPage', 'title' => 'Later page']);

        $later = $this->createContent('Later');

        self::assertSame([['Later', 1]], $this->getPendingRelations(), 'Only relation in draft is kept');
        self::assertCount(1, $this->getRows('tx_interest_deferred_operation', []), 'Operation is kept');

        $connection->update('be_users', ['admin' => 1], ['uid' => 1]);

        $this->setUpBackendUser(1);

        $command = new PendingRelationsCommandController('interest:pendingrelations');

        $command->setApplication(new Application());

        self::assertSame(0, (new CommandTester($command))->execute(['--resolve' => true]));
        self::assertSame((string)$later, $this->getDraftOf('ContentElement')['records']);
        self::assertSame([], $this->getPendingRelations());
    }

    /**
     * Asserts that an exception is thrown, and returns it.
     *
     * @param class-string<\Throwable> $exceptionClass
     */
    protected function assertThrows(string $exceptionClass, callable $callback): \Throwable
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            self::assertInstanceOf($exceptionClass, $exception, $exception->getMessage());

            return $exception;
        }

        self::fail('Exception ' . $exceptionClass . ' is not thrown.');
    }

    protected function createContent(string $remoteId, int $workspaceId = 0, string $pid = 'RootPage'): int
    {
        return $this->create(
            $workspaceId,
            'tt_content',
            $remoteId,
            ['pid' => $pid, 'CType' => 'text', 'header' => $remoteId]
        );
    }

    protected function create(int $workspaceId, string $table, string $remoteId, array $data): int
    {
        (new CreateRecordOperation($this->getRepresentation($workspaceId, $table, $remoteId, $data)))();

        return $this->mappingRepository->get($remoteId);
    }

    protected function update(int $workspaceId, string $table, string $remoteId, array $data): void
    {
        (new UpdateRecordOperation($this->getRepresentation($workspaceId, $table, $remoteId, $data)))();
    }

    protected function delete(int $workspaceId, string $table, string $remoteId): void
    {
        (new DeleteRecordOperation($this->getRepresentation($workspaceId, $table, $remoteId, [])))();
    }

    protected function getRepresentation(
        int $workspaceId,
        string $table,
        string $remoteId,
        array $data
    ): RecordRepresentation {
        return new RecordRepresentation(
            $data,
            new RecordInstanceIdentifier($table, $remoteId, '', (string)$workspaceId)
        );
    }

    /**
     * Adds images to the live record "ContentElement".
     */
    protected function createImages(string $fileRemoteId, array $referenceRemoteIds): void
    {
        $this->create(0, 'sys_file', $fileRemoteId, [
            'fileData' => base64_encode((string)file_get_contents(__DIR__ . '/../Fixtures/Image.jpg')),
            'name' => $fileRemoteId . '.jpg',
        ]);

        $this->update(0, 'tt_content', 'ContentElement', ['CType' => 'image', 'image' => $referenceRemoteIds]);

        foreach ($referenceRemoteIds as $remoteId) {
            $this->create(0, 'sys_file_reference', $remoteId, [
                'pid' => 'RootPage',
                'uid_local' => $fileRemoteId,
                'uid_foreign' => 'ContentElement',
                'tablenames' => 'tt_content',
                'fieldname' => 'image',
            ]);
        }

        self::assertSame(count($referenceRemoteIds), (int)$this->getLive('ContentElement')['image']);
    }

    /**
     * Adds child records to the live record "ContentElement".
     */
    protected function createChildRecords(array $remoteIds): void
    {
        $this->update(0, 'tt_content', 'ContentElement', ['tx_interesttest_children' => $remoteIds]);

        foreach ($remoteIds as $remoteId) {
            $this->create(0, 'tt_content', $remoteId, [
                'pid' => 'RootPage',
                'CType' => 'text',
                'tx_interesttest_parent' => 'ContentElement',
                'tx_interesttest_parent_table' => 'tt_content',
            ]);
        }

        self::assertSame(count($remoteIds), (int)$this->getLive('ContentElement')['tx_interesttest_children']);
    }

    /**
     * @return string[] The remote IDs of the images that exist in the workspace.
     */
    protected function getVisibleImages(array $remoteIds, int $workspaceId): array
    {
        return array_values(
            array_filter(
                $remoteIds,
                fn(string $remoteId): bool => $this->mappingRepository->exists($remoteId, $workspaceId)
            )
        );
    }

    /**
     * Publishes the draft of a record in workspace 1.
     */
    protected function publish(string $remoteId, string $table = 'tt_content'): void
    {
        $uid = $this->mappingRepository->get($remoteId);

        $this->executeCommands([
            $table => [
                $uid => [
                    'version' => [
                        'action' => 'publish',
                        'swapWith' => $this->getDraftOf($remoteId, $table)['uid'],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Discards the draft of a content element in workspace 1.
     */
    protected function discard(string $remoteId): void
    {
        $this->executeCommands([
            'tt_content' => [
                $this->getDraftOf($remoteId)['uid'] => [
                    'version' => ['action' => 'clearWSID'],
                ],
            ],
        ]);
    }

    protected function executeCommands(array $commands): void
    {
        $GLOBALS['BE_USER']->setTemporaryWorkspace(1);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);

        $dataHandler->start([], $commands);
        $dataHandler->process_cmdmap();

        $GLOBALS['BE_USER']->setTemporaryWorkspace(0);

        self::assertSame([], $dataHandler->errorLog);
    }

    protected function resetMappingCache(): void
    {
        (new \ReflectionProperty($this->mappingRepository, 'remoteToLocalIdCache'))->setValue(null, []);
    }

    protected function getLive(string $remoteId, string $table = 'tt_content'): array
    {
        return $this->getRow($table, $this->mappingRepository->get($remoteId));
    }

    protected function getDraftOf(string $remoteId, string $table = 'tt_content'): array
    {
        $draft = $this->findDraftOf($remoteId, $table);

        self::assertIsArray($draft, 'Draft exists');

        return $draft;
    }

    /**
     * Returns the draft in workspace 1.
     */
    protected function findDraftOf(string $remoteId, string $table = 'tt_content'): ?array
    {
        $uid = $this->mappingRepository->get($remoteId);

        return $this->getRows($table, ['t3ver_oid' => $uid, 't3ver_wsid' => 1])[0]
            ?? $this->getRows($table, ['uid' => $uid, 't3ver_wsid' => 1])[0]
            ?? null;
    }

    protected function getRow(string $table, int $uid): array
    {
        $rows = $this->getRows($table, ['uid' => $uid]);

        self::assertCount(1, $rows, 'Record exists');

        return $rows[0];
    }

    /**
     * @return array[]
     */
    protected function getRows(string $table, array $constraints): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);

        $queryBuilder->getRestrictions()->removeAll();

        $queryBuilder->select('*')->from($table);

        foreach ($constraints as $field => $value) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($field, $value));
        }

        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }

    /**
     * @return int[]
     */
    protected function getCategories(int $contentUid): array
    {
        $rows = array_filter(
            $this->getRows('sys_category_record_mm', ['uid_foreign' => $contentUid]),
            static fn(array $row): bool => $row['tablenames'] === 'tt_content' && $row['fieldname'] === 'categories'
        );

        usort($rows, static fn(array $a, array $b): int => $a['sorting_foreign'] <=> $b['sorting_foreign']);

        return array_map(intval(...), array_column($rows, 'uid_local'));
    }

    /**
     * @return array<array{0: string, 1: int}> Remote IDs and workspace IDs.
     */
    protected function getPendingRelations(): array
    {
        return array_map(
            static fn(array $row): array => [$row['remote_id'], (int)$row['workspace']],
            $this->getRows(PendingRelationsRepository::TABLE_NAME, [])
        );
    }
}
