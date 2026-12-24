<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation;

use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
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
     * @var ResponseInterface[]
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

                return Create::promiseFor(array_shift($this->responses) ?? new Response(404));
            };
        };
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['interestTest']);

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
}
