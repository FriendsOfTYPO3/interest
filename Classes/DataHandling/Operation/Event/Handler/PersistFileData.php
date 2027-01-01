<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\AbstractRecordOperationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\StopRecordOperationException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationEventHandlerInterface;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\IdentityConflictException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\NotFoundException;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\Exception\ExistingTargetFileNameException;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\Exception\FolderDoesNotExistException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\InaccessibleFolder;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\Security\FileNameValidator;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

/**
 * Intercepts a sys_file request to store the file data in the filesystem.
 */
#[AsEventListener(
    identifier: 'persistFileData',
    event: RecordOperationSetupEvent::class,
    before: 'deferSysFileReferenceRecordOperation'
)]
class PersistFileData implements RecordOperationEventHandlerInterface
{
    /**
     * Name of the folder for temporary files in the file upload folder.
     */
    protected const TEMPORARY_FOLDER_NAME = '_temp_';

    protected RemoteIdMappingRepository $mappingRepository;

    protected AbstractRecordOperationEvent $event;
    public function __construct(
        protected ResourceFactory $resourceFactory,
        private readonly OnlineMediaHelperRegistry $onlineMediaHelperRegistry
    ) {
    }

    /**
     * @param AbstractRecordOperationEvent $event
     * @throws \RuntimeException
     */
    public function __invoke(AbstractRecordOperationEvent $event): void
    {
        if ($event->getRecordOperation() instanceof DeleteRecordOperation) {
            return;
        }

        $this->event = $event;

        if ($this->event->getRecordOperation()->getTable() !== 'sys_file') {
            return;
        }

        $data = $this->event->getRecordOperation()->getDataForDataHandler();

        $fileBaseName = $data['name'] ?? '';

        $this->validateFileName($fileBaseName);

        if (Context::isDryRun()) {
            $this->event->getRecordOperation()->setDataForDataHandler(
                array_diff_key($data, array_flip(['fileData', 'url', 'name']))
            );

            return;
        }

        $settings = GeneralUtility::makeInstance(ConfigurationProvider::class)->getSettings();

        $storagePath = $this->event->getRecordOperation()->getContentObjectRenderer()->stdWrap(
            $settings['persistence.']['fileUploadFolderPath'],
            $settings['persistence.']['fileUploadFolderPath.'] ?? []
        );

        $this->resourceFactory = $this->resourceFactory;

        $storage = GeneralUtility::makeInstance(StorageRepository::class)->findByCombinedIdentifier($storagePath);

        $downloadFolder = $this->getDownloadFolder($storagePath, $storage, $settings['persistence.'], $fileBaseName);

        $replaceFile = null;

        if (
            $this->event->getRecordOperation()::class === CreateRecordOperation::class
            && $storage->hasFileInFolder($fileBaseName, $downloadFolder)
        ) {
            [$fileBaseName, $replaceFile] = $this->handleExistingFile(
                $fileBaseName,
                $downloadFolder
            );
        }

        $this->mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        if ($replaceFile) {
            $downloadFolder = $this->getTemporaryFolder($storagePath);

            $fileBaseName = $this->getUniqueFileName($fileBaseName, $downloadFolder);
        }

        $file = $this->getFileWithContent($data, $downloadFolder, $fileBaseName);

        if ($replaceFile) {
            $temporaryFile = $file;

            try {
                $file = $storage->replaceFile(
                    $replaceFile,
                    $temporaryFile->getForLocalProcessing()
                );
            } finally {
                $temporaryFile->delete();
            }
        }

        unset($data['fileData']);
        unset($data['url']);
        unset($data['name']);

        if (!$file instanceof File) {
            throw new \RuntimeException(
                'File object is not instance of "' . File::class . '".',
                1649851198001
            );
        }

        $this->event->getRecordOperation()->setUid($file->getUid());

        $this->event->getRecordOperation()->setDataForDataHandler($data);
    }

    /**
     * @param string $fileBaseName
     * @throws InvalidArgumentException
     */
    protected function validateFileName(string $fileBaseName): void
    {
        if (!GeneralUtility::makeInstance(FileNameValidator::class)->isValid($fileBaseName)) {
            throw new InvalidArgumentException(
                'Invalid file name: "' . $fileBaseName . '"',
                1634664683340
            );
        }
    }

    /**
     * Creates the file object in FAL.
     *
     * @param Folder $downloadFolder
     * @param string $fileBaseName
     * @return File
     * @throws NotFoundException
     */
    protected function createFileObject(
        Folder $downloadFolder,
        string $fileBaseName
    ): File {
        if ($this->event->getRecordOperation()::class === CreateRecordOperation::class) {
            return $downloadFolder->createFile($fileBaseName);
        }

        try {
            $file = $this->resourceFactory->getFileObject(
                $this->mappingRepository->get($this->event->getRecordOperation()->getRemoteId())
            );
        } catch (FileDoesNotExistException) {
            if ($this->mappingRepository->get($this->event->getRecordOperation()->getRemoteId()) === 0) {
                throw new NotFoundException(
                    'The file with remote ID "' . $this->event->getRecordOperation()->getRemoteId()
                    . '" does not exist in this TYPO3 instance.',
                    1634668710602
                );
            }

            throw new NotFoundException(
                'The file with remote ID "' . $this->event->getRecordOperation()->getRemoteId() . '" and UID '
                . '"' . $this->mappingRepository->get($this->event->getRecordOperation()->getRemoteId())
                . '" does not exist.',
                1634668857809
            );
        }

        $this->renameFile($file, $fileBaseName);

        return $file;
    }

    /**
     * Decode base64-encoded file data.
     *
     * @param string $fileData
     * @return string
     */
    protected function handleBase64Input(string $fileData): string
    {
        $stream = fopen('php://temp', 'rw');

        stream_filter_append($stream, 'convert.base64-decode', STREAM_FILTER_WRITE);

        $length = fwrite($stream, $fileData);

        rewind($stream);

        $fileContent = fread($stream, $length);

        fclose($stream);

        return $fileContent;
    }

    /**
     * Handle file data download from a URL.
     *
     * @param string $url
     * @return string|null
     * @throws ClientException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     */
    protected function fetchContentFromUrl(string $url): ?string
    {
        /** @var RequestFactory $httpClient */
        $httpClient = GeneralUtility::makeInstance(RequestFactory::class);

        $metaData = $this->mappingRepository->getMetaDataValue(
            $this->event->getRecordOperation()->getRemoteId(),
            self::class
        ) ?? [];

        $headers = [];

        if (($metaData['date'] ?? []) !== []) {
            $headers['If-Modified-Since'] = $metaData['date'];
        }

        if (($metaData['etag'] ?? []) !== []) {
            $headers['If-None-Match'] = $metaData['etag'];
        }

        try {
            $response = $httpClient->request($url, 'GET', ['headers' => $headers]);
        } catch (ClientException $exception) {
            if ($exception->getCode() >= 400) {
                throw new NotFoundException(
                    'Request failed. URL: "' . $url . '" Message: "' . $exception->getMessage() . '"',
                    1634667759711,
                    $exception
                );
            }

            throw $exception;
        } catch (GuzzleException $exception) {
            // The server can't be reached or has a problem.
            throw new InvalidArgumentException(
                'Request failed. URL: "' . $url . '" Message: "' . $exception->getMessage() . '"',
                1798710915,
                $exception
            );
        }

        if ($response->getStatusCode() === 304) {
            return null;
        }

        $this->mappingRepository->setMetaDataValue(
            $this->event->getRecordOperation()->getRemoteId(),
            self::class,
            [
                'date' => $response->getHeader('Date'),
                'etag' => $response->getHeader('ETag'),
            ]
        );

        return $response->getBody()->getContents();
    }

    /**
     * Rename a file if the file name has changed.
     *
     * @param File $file
     * @param string $fileName
     * @throws ExistingTargetFileNameException
     */
    protected function renameFile(File $file, string $fileName)
    {
        if ($file->getStorage()->sanitizeFileName($fileName) !== $file->getName()) {
            $file->rename($fileName);
        }
    }

    /**
     * @param string $storagePath
     * @param ResourceStorage $storage
     * @param array $persistenceSettings
     * @param string $fileBaseName
     * @return Folder|InaccessibleFolder|void
     */
    protected function getDownloadFolder(
        string $storagePath,
        ResourceStorage $storage,
        array $persistenceSettings,
        string $fileBaseName
    ) {
        try {
            $downloadFolder = $this->resourceFactory->getFolderObjectFromCombinedIdentifier($storagePath);
        } catch (FolderDoesNotExistException) {
            [, $folderPath] = explode(':', $storagePath);

            $downloadFolder = $storage->createFolder($folderPath);
        }

        $hashedSubfolders = (int)$this->event->getRecordOperation()->getContentObjectRenderer()->stdWrap(
            $persistenceSettings['hashedSubfolders'],
            $persistenceSettings['hashedSubfolders.'] ?? []
        );

        if ($hashedSubfolders > 0) {
            $fileNameHash = $fileBaseName === '' ? bin2hex(random_bytes($hashedSubfolders)) : md5($fileBaseName);
            for ($i = 0; $i < $hashedSubfolders; $i++) {
                $subfolderName = substr($fileNameHash, $i, 1);

                if ($downloadFolder->hasFolder($subfolderName)) {
                    $downloadFolder = $downloadFolder->getSubfolder($subfolderName);

                    continue;
                }

                $downloadFolder = $downloadFolder->createFolder($subfolderName);
            }
        }

        return $downloadFolder;
    }

    /**
     * Returns the folder for temporary files when replacing an existing file. The folder is created in the file upload
     * folder if it doesn't exist.
     *
     * @param string $storagePath The combined identifier of the file upload folder.
     * @return Folder
     */
    protected function getTemporaryFolder(string $storagePath): Folder
    {
        $uploadFolder = $this->resourceFactory->getFolderObjectFromCombinedIdentifier($storagePath);

        if ($uploadFolder->hasFolder(self::TEMPORARY_FOLDER_NAME)) {
            return $uploadFolder->getSubfolder(self::TEMPORARY_FOLDER_NAME);
        }

        return $uploadFolder->createFolder(self::TEMPORARY_FOLDER_NAME);
    }

    /**
     * Retrieves a file from a MediaHelper-compatible URL.
     *
     * @param string $url
     * @param Folder $downloadFolder
     * @param string $fileBaseName
     * @return File|null
     */
    protected function getFileFromMediaUrl(string $url, Folder $downloadFolder, string $fileBaseName): ?File
    {
        $onlineMediaHelperRegistry = $this->onlineMediaHelperRegistry;

        $file = $onlineMediaHelperRegistry->transformUrlToFile(
            $url,
            $downloadFolder,
            $onlineMediaHelperRegistry->getSupportedFileExtensions()
        );

        if ($file !== null && $fileBaseName !== '' && $file->exists()) {
            $mediaFileName = $downloadFolder->getStorage()->sanitizeFileName(
                pathinfo($fileBaseName, PATHINFO_FILENAME) . '.' . $file->getExtension()
            );

            $file->rename($mediaFileName);
        }
        return $file;
    }

    /**
     * @param array $data
     * @param Folder $downloadFolder
     * @param string $fileBaseName
     * @return File
     * @throws InvalidArgumentException
     */
    protected function getFileWithContent(array $data, Folder $downloadFolder, string $fileBaseName): File
    {
        $file = null;
        $fileContent = null;

        if (($data['fileData'] ?? '') !== '') {
            $fileContent = $this->handleBase64Input($data['fileData']);
        } elseif (($data['url'] ?? '') !== '') {
            $file = $this->getFileFromMediaUrl($data['url'], $downloadFolder, $fileBaseName);

            if (!$file instanceof File) {
                $fileContent = $this->fetchContentFromUrl($data['url']);
            }
        } else {
            $fileContent = '';
        }

        // @extensionScannerIgnoreLine
        if ($fileContent === '' || ($file instanceof File && $file->getSize() === 0)) {
            $this->handleEmptyFile();
        }

        if ($fileBaseName === '' && !$file instanceof File) {
            throw new InvalidArgumentException(
                'Empty file name.',
                1643987693168
            );
        }

        if (!$file instanceof File) {
            $file = $this->createFileObject($downloadFolder, $fileBaseName);

            // The content is null if the file at the URL has not been modified since it was last fetched.
            if ($fileContent !== null) {
                $file->setContents($fileContent);
            }
        }

        return $file;
    }

    /**
     * Returns a unique file name within $folder.
     *
     * @param string $fileName
     * @param Folder $folder
     * @return string
     * @throws \RuntimeException
     */
    protected function getUniqueFileName(string $fileName, Folder $folder): string
    {
        $maxNumber = 99;

        if (!$folder->hasFile($fileName)) {
            return $fileName;
        }

        $fileInfo = PathUtility::pathinfo($fileName);

        $originalExtension = ($fileInfo['extension'] ?? '') !== '' ? '.' . $fileInfo['extension'] : '';

        $fileName = $fileInfo['filename'];

        $newFileName = '';

        for ($a = 1; $a <= $maxNumber + 1; $a++) {
            if ($a <= $maxNumber) {
                $insert = '_' . sprintf('%02d', $a);
            } else {
                $insert = '_' . substr(md5(StringUtility::getUniqueId()), 0, 6);
            }

            $newFileName = $fileName . $insert . $originalExtension;

            if (!$folder->getStorage()->hasFileInFolder($newFileName, $folder)) {
                return $newFileName;
            }
        }

        throw new \RuntimeException(
            'Last possible name "' . $newFileName . '" is already taken.',
            1649841992746
        );
    }

    /**
     * @param string $fileBaseName
     * @param Folder $downloadFolder
     * @return array
     * @throws IdentityConflictException
     */
    protected function handleExistingFile(string $fileBaseName, Folder $downloadFolder): array
    {
        $handleExistingFile = DuplicationBehavior::tryFrom(
            (string)(GeneralUtility::makeInstance(ExtensionConfiguration::class)
                ->get('interest', 'handleExistingFile') ?? '')
        ) ?? DuplicationBehavior::CANCEL;

        if ($handleExistingFile === DuplicationBehavior::CANCEL) {
            throw new IdentityConflictException(
                'File "' . $fileBaseName . '" already exists in "' . $downloadFolder->getReadablePath() . '".',
                1634666560886
            );
        }

        if ($handleExistingFile === DuplicationBehavior::RENAME) {
            $fileBaseName = $this->getUniqueFileName($fileBaseName, $downloadFolder);
        }

        $replaceFile = null;

        if ($handleExistingFile === DuplicationBehavior::REPLACE) {
            $replaceFile = $downloadFolder->getStorage()->getFileInFolder($fileBaseName, $downloadFolder);
        }

        return [$fileBaseName, $replaceFile];
    }

    /**
     * Handle empty files based on instructions in $data[emptyFileHandling].
     *
     * @throws StopRecordOperationException if $data[emptyFileHandling] === 1
     * @throws InvalidArgumentException if $data[emptyFileHandling] === 2
     */
    protected function handleEmptyFile(): void
    {
        $handleEmptyFile = GeneralUtility::makeInstance(ExtensionConfiguration::class)
            ->get('interest', 'handleEmptyFile') ?? 0;

        switch ((int)$handleEmptyFile) {
            case 1:
                throw new StopRecordOperationException('Empty file', 1692921622763);
            case 2:
                throw new InvalidArgumentException('Empty file', 1692921660432);
        }
    }
}
