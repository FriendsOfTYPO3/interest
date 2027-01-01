<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler;

use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Tests that a dry run shows the prepared data and doesn't change anything.
 */
class DryRunTest extends AbstractRecordRequestHandlerTestCase
{
    private const HEADERS = ['Interest-Dry-Run' => 'true'];

    #[Test]
    public function preparedDataIsReturned(): void
    {
        $record = ['pid' => 'RootPage', 'CType' => 'text', 'header' => 'Dry'];

        $before = $this->getState();

        $response = $this->sendJsonRequest('PATCH', 'tt_content/Dry', $record, 200, self::HEADERS);

        self::assertEquals(
            [
                'success' => true,
                'message' => 'Dry run. No data has been saved.',
                'operation' => 'create',
                'data' => ['pid' => $this->mappingRepository->get('RootPage'), 'CType' => 'text', 'header' => 'Dry'],
                'dryRun' => true,
            ],
            $response
        );
        self::assertSame($before, $this->getState());
        self::assertFalse(Context::isDryRun());

        $response = $this->sendJsonRequest('PATCH', 'tt_content/Dry', $record);

        self::assertSame('created', $response['status']);
        self::assertArrayNotHasKey('dryRun', $response);
    }

    #[Test]
    public function batchRequestDoesNotChangeAnything(): void
    {
        $before = $this->getState();

        $response = $this->sendJsonRequest(
            'PATCH',
            '',
            [
                'pages' => [
                    'DryPage' => ['pid' => 'RootPage', 'title' => 'Dry'],
                    'Dummy1234Page' => ['title' => 'Changed'],
                ],
                'sys_file' => [
                    'DryFile' => ['name' => 'dry.txt', 'fileData' => base64_encode('Dry')],
                    'DryRemoteFile' => ['name' => 'dry2.txt', 'url' => 'https://interest.invalid/dry.txt'],
                    'DryInvalidFile' => ['name' => 'dry.php', 'fileData' => base64_encode('Dry')],
                ],
                'tt_content' => [
                    'DryContent' => ['pid' => 'DryPage', 'CType' => 'image', 'image' => ['DryReference']],
                    'ContentElement' => ['categories' => ['MissingCategory']],
                    'DryInvalidField' => ['pid' => 'RootPage', 'heading' => 'Wrong'],
                ],
                'sys_file_reference' => [
                    'DryReference' => ['pid' => 'DryPage', 'uid_local' => 'DryFile'],
                ],
            ],
            207,
            self::HEADERS
        );

        self::assertSame($before, $this->getState());
        self::assertTrue($response['dryRun']);
        self::assertSame(2, $response['unsuccessful']);

        $results = array_map(
            static fn(array $records): array => array_map(
                static fn(array $record): array => $record[''][''],
                $records
            ),
            $response['statuses']
        );

        self::assertSame('create', $results['pages']['DryPage']['operation']);
        self::assertSame(
            [
                'success' => true,
                'operation' => 'update',
                'uid' => $this->mappingRepository->get('Dummy1234Page'),
                'data' => ['title' => 'Changed'],
            ],
            $results['pages']['Dummy1234Page']
        );
        self::assertSame([], $results['sys_file']['DryFile']['data']);
        self::assertTrue($results['sys_file']['DryRemoteFile']['success']);
        self::assertFalse($results['sys_file']['DryInvalidFile']['success']);
        self::assertSame(['CType' => 'image'], $results['tt_content']['DryContent']['data']);
        self::assertEquals(
            ['pid' => ['DryPage'], 'image' => ['DryReference']],
            $results['tt_content']['DryContent']['pendingRelations']
        );
        self::assertSame(
            ['categories' => ['MissingCategory']],
            $results['tt_content']['ContentElement']['pendingRelations']
        );
        self::assertFalse($results['tt_content']['DryInvalidField']['success']);
        self::assertEquals(
            ['pid' => ['DryPage'], 'uid_local' => ['DryFile']],
            $results['sys_file_reference']['DryReference']['pendingRelations']
        );
    }

    #[Test]
    public function recordIsNotDeleted(): void
    {
        $before = $this->getState();

        $response = $this->sendJsonRequest('DELETE', 'tt_content/ContentElement', [], 200, self::HEADERS);

        self::assertSame('delete', $response['operation']);
        self::assertSame($this->mappingRepository->get('ContentElement'), $response['uid']);
        self::assertSame($before, $this->getState());
    }

    #[Test]
    public function unchangedRecordIsNotTouched(): void
    {
        $this->sendJsonRequest('PATCH', 'tt_content/ContentElement', ['header' => 'Same']);

        $this
            ->getConnectionPool()
            ->getConnectionForTable(RemoteIdMappingRepository::TABLE_NAME)
            ->update(RemoteIdMappingRepository::TABLE_NAME, ['touched' => 1], ['remote_id' => 'ContentElement']);

        $response = $this->sendJsonRequest(
            'PATCH',
            'tt_content/ContentElement',
            ['header' => 'Same'],
            200,
            self::HEADERS
        );

        self::assertSame('unchanged', $response['status']);
        self::assertSame(1, $this->mappingRepository->touched('ContentElement'));
    }

    #[Test]
    public function errorIsReturned(): void
    {
        $before = $this->getState();

        $this->sendJsonRequest('POST', 'pages/RootPage', ['title' => 'Existing'], 409, self::HEADERS);

        self::assertFalse(Context::isDryRun());
        self::assertSame($before, $this->getState());
    }

    /**
     * @return array<string, array> The contents of the database and the names of uploaded files.
     */
    private function getState(): array
    {
        $state = [
            'files' => GeneralUtility::getAllFilesAndFoldersInPath([], Environment::getPublicPath() . '/fileadmin/'),
        ];

        $connection = $this->getConnectionPool()->getConnectionByName('Default');

        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            // Caches, and tables changed by logging in.
            if (str_starts_with($table, 'cache_') || in_array($table, ['be_users', 'be_sessions'], true)) {
                continue;
            }

            $state[$table] = [];

            foreach ($connection->select(['*'], $table)->fetchAllAssociative() as $row) {
                $state[$table][] = json_encode($row);
            }

            // The order isn't defined.
            sort($state[$table]);
        }

        return $state;
    }
}
