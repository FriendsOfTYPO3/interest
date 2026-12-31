<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\IdentityConflictException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Tests for persisting files from file data or a URL.
 *
 * HTTP requests are not sent. Responses are taken from $responses in the order they were added. If there are no more
 * responses, the response is "404 Not Found".
 */
class PersistFileDataTest extends AbstractRecordOperationFunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    /**
     * @var array<ResponseInterface|ConnectException>
     */
    protected array $responses = [];

    /**
     * @var RequestInterface[]
     */
    protected array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['interestTest'] = function (callable $handler): callable {
            return function (RequestInterface $request): PromiseInterface {
                $this->requests[] = $request;

                $response = array_shift($this->responses) ?? new Response(404);

                return $response instanceof ConnectException
                    ? Create::rejectionFor($response)
                    : Create::promiseFor($response);
            };
        };
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['interestTest']);

        $this->setExtensionConfiguration([]);

        parent::tearDown();
    }

    #[Test]
    public function fileFromUrlKeepsContentIfNotModified(): void
    {
        $url = 'https://www.example.com/notModifiedFile.txt';

        $this->responses[] = new Response(200, ['ETag' => '"version1"'], 'Original content');

        $uid = $this->createRecord('sys_file', 'NotModifiedFile', [
            'url' => $url,
            'name' => 'notModifiedFile.txt',
        ]);

        $this->responses[] = new Response(304);

        (new UpdateRecordOperation(
            new RecordRepresentation(
                [
                    'url' => $url,
                    'name' => 'renamedNotModifiedFile.txt',
                ],
                new RecordInstanceIdentifier('sys_file', 'NotModifiedFile')
            )
        ))();

        $lastRequest = end($this->requests);

        self::assertInstanceOf(RequestInterface::class, $lastRequest);
        self::assertSame($url, (string)$lastRequest->getUri());
        self::assertSame('"version1"', $lastRequest->getHeaderLine('If-None-Match'));

        $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject($uid);

        self::assertSame('renamedNotModifiedFile.txt', $file->getName(), 'File is renamed');
        self::assertSame('Original content', $file->getContents(), 'File content is unchanged');
    }

    public static function failedDownloadDataProvider(): array
    {
        return [
            'server error' => [new Response(503)],
            'server not reachable' => [
                new ConnectException('Connection refused', new Request('GET', 'https://www.example.com/')),
            ],
        ];
    }

    #[Test]
    #[DataProvider('failedDownloadDataProvider')]
    public function failedDownloadIsExplained(ResponseInterface|ConnectException $response): void
    {
        $this->responses[] = $response;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Request failed. URL: "https://www.example.com/failing.txt"');

        $this->createRecord('sys_file', 'FailedDownload', [
            'url' => 'https://www.example.com/failing.txt',
            'name' => 'failing.txt',
        ]);
    }

    #[Test]
    public function fileFromMediaUrlIsNotHandledAsEmptyFile(): void
    {
        $extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class);

        // Fail on empty files.
        $extensionConfiguration->set('interest', ['handleEmptyFile' => '2']);

        // oEmbed data used by TYPO3 to name the YouTube file.
        $this->responses[] = new Response(
            200,
            ['Content-Type' => 'application/json'],
            '{"title":"YouTube video"}'
        );

        try {
            $uid = $this->createRecord('sys_file', 'MediaUrlFile', [
                'url' => 'https://www.youtube.com/watch?v=aBcDeFgHiJk',
                'name' => 'mediaUrlFile.youtube',
            ]);

            $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject($uid);

            self::assertSame('mediaUrlFile.youtube', $file->getName(), 'File is renamed');
            self::assertSame('aBcDeFgHiJk', $file->getContents(), 'File contains the YouTube video ID');
        } finally {
            $extensionConfiguration->set('interest', ['handleEmptyFile' => '0']);
        }
    }

    #[Test]
    public function existingFileIsKeptIfHandleExistingFileIsCancel(): void
    {
        $this->setExtensionConfiguration(['handleExistingFile' => 'cancel']);

        $uid = $this->createFileFromData('CancelFile1', 'cancelFile.txt', 'First file');

        $exceptionThrown = false;

        try {
            $this->createFileFromData('CancelFile2', 'cancelFile.txt', 'Second file');
        } catch (IdentityConflictException) {
            $exceptionThrown = true;
        }

        self::assertTrue($exceptionThrown, 'Creating a file with the name of an existing file throws an exception');

        $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject($uid);

        self::assertSame('First file', $file->getContents(), 'Existing file is unchanged');
        self::assertSame(
            0,
            GeneralUtility::makeInstance(RemoteIdMappingRepository::class)->get('CancelFile2'),
            'Remote ID is not mapped'
        );
    }

    #[Test]
    public function newFileIsRenamedIfHandleExistingFileIsRename(): void
    {
        $this->setExtensionConfiguration(['handleExistingFile' => 'rename']);

        $uid1 = $this->createFileFromData('RenameFile1', 'renameFile.txt', 'First file');
        $uid2 = $this->createFileFromData('RenameFile2', 'renameFile.txt', 'Second file');

        self::assertNotSame($uid1, $uid2, 'New file is created');

        $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
        $file1 = $resourceFactory->getFileObject($uid1);
        $file2 = $resourceFactory->getFileObject($uid2);

        self::assertSame('renameFile.txt', $file1->getName(), 'Existing file keeps its name');
        self::assertSame('First file', $file1->getContents(), 'Existing file is unchanged');
        self::assertSame('renameFile_01.txt', $file2->getName(), 'New file is renamed');
        self::assertSame('Second file', $file2->getContents(), 'New file has new content');
    }

    #[Test]
    public function existingFileIsReplacedIfHandleExistingFileIsReplace(): void
    {
        $this->setExtensionConfiguration(['handleExistingFile' => 'replace']);

        $uid1 = $this->createFileFromData('ReplaceFile1', 'replaceFile.txt', 'First file');
        $uid2 = $this->createFileFromData('ReplaceFile2', 'replaceFile.txt', 'Second file');

        self::assertSame($uid1, $uid2, 'Existing file is used');

        $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject($uid1);

        self::assertSame('replaceFile.txt', $file->getName(), 'Existing file keeps its name');
        self::assertSame('Second file', $file->getContents(), 'Existing file has new content');

        $temporaryFolder = $file->getParentFolder()->getSubfolder('_temp_');

        self::assertSame([], $temporaryFolder->getFiles(), 'Temporary file is deleted');
    }

    /**
     * Creates a sys_file record from base64-encoded file data.
     *
     * @return int The UID of the file.
     */
    protected function createFileFromData(string $remoteId, string $name, string $content): int
    {
        (new CreateRecordOperation(
            new RecordRepresentation(
                [
                    'fileData' => base64_encode($content),
                    'name' => $name,
                ],
                new RecordInstanceIdentifier('sys_file', $remoteId)
            )
        ))();

        return GeneralUtility::makeInstance(RemoteIdMappingRepository::class)->get($remoteId);
    }

    /**
     * Sets the extension configuration. Settings that are not in $configuration get their default value.
     *
     * @param array<string, string> $configuration
     */
    protected function setExtensionConfiguration(array $configuration): void
    {
        GeneralUtility::makeInstance(ExtensionConfiguration::class)->set(
            'interest',
            array_merge(
                [
                    'entryPoint' => 'rest',
                    'tokenLifetime' => '86400',
                    'handleExistingFile' => 'cancel',
                    'handleEmptyFile' => '0',
                    'log' => '0',
                    'logMs' => '0',
                ],
                $configuration
            )
        );
    }
}
