<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\RequestHandler;

use FriendsOfTYPO3\Interest\BackgroundProcessing\JobQueue;
use FriendsOfTYPO3\Interest\BackgroundProcessing\ProcessJobMessageHandler;
use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\Database\RelationHandlerWithoutReferenceIndex;
use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception\StopRecordOperationException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Exception\AbstractException;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Result\DryRunResult;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Result\OperationResult;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Result\ResultInterface;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\AbstractRequestHandlerException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\RequestHandler\ExceptionConverter\OperationToRequestHandlerExceptionConverter;
use FriendsOfTYPO3\Interest\Utility\ErrorUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Utility\GeneralUtility;

abstract class AbstractRecordRequestHandler extends AbstractRequestHandler
{
    /**
     * @const bool If true, we don't expect any more data than what can be passed in the URL. E.g. DELETE operations.
     */
    protected const EXPECT_EMPTY_REQUEST = false;

    /**
     * @var array The data array to be processed.
     */
    protected array $data = [];

    /**
     * @var array Metadata for the processing.
     */
    protected array $metaData = [];

    /**
     * @var bool If true, the operations are only prepared, not executed.
     */
    protected bool $isDryRun = false;

    /**
     * @var bool If true, the request is added to the message queue.
     */
    protected bool $isBackground = false;

    /**
     * @var array The decoded request body.
     */
    private array $parsedBody = [];

    private ?AbstractRecordOperation $executedOperation = null;

    /**
     * @param array $entryPointParts
     * @param ServerRequestInterface $request
     * @param array|null $parsedBody Supply parsed JSON body as associative array to avoid parsing JSON twice.
     */
    public function __construct(array $entryPointParts, ServerRequestInterface $request, ?array $parsedBody = null)
    {
        parent::__construct($entryPointParts, $request);

        Context::setDisableReferenceIndex(
            filter_var(
                $request->getHeader('Interest-Disable-Reference-Index')[0] ?? 'false',
                FILTER_VALIDATE_BOOLEAN
            )
        );

        if (Context::isDisableReferenceIndex()) {
            $GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][RelationHandler::class] = [
                'className' => RelationHandlerWithoutReferenceIndex::class,
            ];
        }

        $this->compileData($parsedBody);
    }

    /**
     * Correctly compiles the $data and $metaData.
     *
     * @param array|null $parsedBody Supply parsed JSON body as associative array to avoid parsing JSON twice.
     *
     * phpcs:disable Generic.Metrics.CyclomaticComplexity
     */
    protected function compileData(?array $parsedBody = null): void
    {
        if ($parsedBody === null) {
            $parsedBody = $this->parseRequestBody();
        }

        $this->parsedBody = $parsedBody;
        $this->isDryRun = $this->resolveFlag('dryRun', 'Interest-Dry-Run');
        $this->isBackground = $this->resolveFlag('background', 'Interest-Background');

        if (!static::EXPECT_EMPTY_REQUEST && $parsedBody === []) {
            return;
        }

        if (is_string($parsedBody['metaData'] ?? null)) {
            $parsedBody['metaData'] = $this->decodeJson($parsedBody['metaData']);
        }

        if (is_array($parsedBody['metaData'] ?? null)) {
            $this->metaData = $parsedBody['metaData'];
        }

        if (is_string($parsedBody['data'] ?? null)) {
            $parsedBody['data'] = $this->decodeJson($parsedBody['data']);
        }

        $data = $parsedBody['data'] ?? [];

        $table = $this->getEntryPointParts()[0] ?? $parsedBody['table'] ?? null;

        $remoteId = $this->getEntryPointParts()[1] ?? $parsedBody['remoteId'] ?? null;

        $language = $this->getEntryPointParts()[2]
            ?? $parsedBody['language']
            ?? $this->getRequest()->getQueryParams()['language']
            ?? null;

        $workspace = $this->getEntryPointParts()[3]
            ?? $parsedBody['workspace']
            ?? $this->getRequest()->getQueryParams()['workspace']
            ?? null;

        $data = $this->formatDataArray(
            $data,
            $table,
            $remoteId,
            $language,
            // An integer if it is supplied as a number in the JSON data.
            $workspace === null ? null : (string)$workspace
        );

        $this->data = $data;
    }

    /**
     * @return ResponseInterface
     * phpcs:disable Squiz.Commenting.FunctionCommentThrowTag
     */
    public function handle(): ResponseInterface
    {
        if ($this->data === [] && !static::EXPECT_EMPTY_REQUEST) {
            return GeneralUtility::makeInstance(
                JsonResponse::class,
                [
                    'success' => false,
                    'message' => 'The request contained insufficient or no data',
                ],
                400
            );
        }

        if ($this->isBackground) {
            return $this->addToQueue();
        }

        $results = $this->isDryRun ? $this->prepareOperations() : $this->handleOperations();

        if ($results === []) {
            return GeneralUtility::makeInstance(
                JsonResponse::class,
                [
                    'success' => true,
                    'message' => 'No operations supplied',
                ],
                422
            );
        }

        return count($results) === 1
            ? $this->createSingleResponse(current($results)[1])
            : $this->createBatchResponse($results);
    }

    /**
     * Returns true if a property in the request body or an HTTP header is true. The request body takes precedence.
     *
     * @param string $property
     * @param string $header
     * @return bool
     */
    private function resolveFlag(string $property, string $header): bool
    {
        return filter_var(
            $this->parsedBody[$property] ?? $this->getRequest()->getHeader($header)[0] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );
    }

    /**
     * Adds the request to the message queue. It will be processed by a new instance of this class.
     *
     * @return ResponseInterface
     * @see ProcessJobMessageHandler
     */
    private function addToQueue(): ResponseInterface
    {
        $request = $this->getRequest();

        $jobIdentifier = GeneralUtility::makeInstance(JobQueue::class)->add(
            static::class,
            $this->getEntryPointParts(),
            $request->getQueryParams(),
            Context::isDisableReferenceIndex() ? ['Interest-Disable-Reference-Index' => ['true']] : [],
            ['background' => false, 'dryRun' => $this->isDryRun] + $this->parsedBody
        );

        return GeneralUtility::makeInstance(
            JsonResponse::class,
            [
                'success' => true,
                'message' => 'The request will be processed in the background.',
                'job' => $jobIdentifier,
            ],
            202
        );
    }

    /**
     * @param ResultInterface $result
     * @return ResponseInterface
     */
    private function createSingleResponse(ResultInterface $result): ResponseInterface
    {
        return GeneralUtility::makeInstance(
            JsonResponse::class,
            [
                'success' => true,
                'message' => '1 operation completed successfully.',
                ...$result->toArray(),
                ...$this->getDryRunProperties(),
            ],
            200
        );
    }

    /**
     * @param list<array{0: RecordInstanceIdentifier, 1: ResultInterface}> $results
     * @return ResponseInterface
     */
    private function createBatchResponse(array $results): ResponseInterface
    {
        $statuses = [];
        $failedCount = 0;

        foreach ($results as [$identifier, $result]) {
            $language = (string)$identifier->getLanguageCode();
            $workspace = (string)$identifier->getWorkspace();

            $statuses[$identifier->getTable()][$identifier->getRemoteId()][$language][$workspace] = $result->toArray();

            $failedCount += $result->isSuccess() ? 0 : 1;
        }

        $totalCount = count($results);
        $successfulCount = $totalCount - $failedCount;

        return GeneralUtility::makeInstance(
            JsonResponse::class,
            [
                'success' => $failedCount === 0,
                'message' => $failedCount === 0
                    ? $totalCount . ' operations completed successfully.'
                    : $failedCount . ' operations failed while ' . $successfulCount
                        . ' operations completed successfully.',
                'statuses' => $statuses,
                'total' => $totalCount,
                'successful' => $successfulCount,
                'unsuccessful' => $failedCount,
                ...$this->getDryRunProperties(),
            ],
            $failedCount === 0 ? 200 : 207
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getDryRunProperties(): array
    {
        return $this->isDryRun ? ['message' => 'Dry run. No data has been saved.', 'dryRun' => true] : [];
    }

    /**
     * Handle a single record operation using execute().
     *
     * @param RecordRepresentation $recordRepresentation
     */
    abstract protected function handleSingleOperation(
        RecordRepresentation $recordRepresentation
    ): void;

    /**
     * Executes an operation and remembers it, so the response can tell what happened. In a dry run, invoking the
     * operation does nothing.
     *
     * @param AbstractRecordOperation $operation
     */
    protected function execute(AbstractRecordOperation $operation): void
    {
        $operation();

        $this->executedOperation = $operation;
    }

    /**
     * @param array<string|array> $array
     * @return bool True if the object contains any other value than objects.
     */
    private function isRecordData(array $array): bool
    {
        $item = array_pop($array) ?? '';

        return is_scalar($item) || array_is_list($item);
    }

    /**
     * Compile $data into a multidimensional array like this:
     *
     * $data = [
     *     tableName => [
     *         remoteId => [
     *             language => [
     *                 workspace => [
     *                      // Key-value pairs of record data.
     *                 ],
     *                 ...
     *             ],
     *             ...
     *         ],
     *         ...
     *     ],
     *     ...
     * ];
     *
     * @param array $data
     * @param string|null $table
     * @param string|null $remoteId
     * @param string|null $language
     * @param string|null $workspace
     * @return array
     */
    protected function formatDataArray(
        array $data,
        ?string $table,
        ?string $remoteId,
        ?string $language,
        ?string $workspace
    ): array {
        $layerCount = 0;

        if ($table !== null) {
            $layerCount++;
        }

        if ($remoteId !== null) {
            $layerCount++;
        }

        if (!$this->isRecordData($data) && $data !== []) {
            $currentLayer = $data;
            do {
                $layerCount++;

                $currentLayer = current((array)$currentLayer);
            } while ($currentLayer !== false && !$this->isRecordData($currentLayer));

            $addDimensions = function (&$item) use (&$addDimensions, $layerCount, $workspace, $language) {
                if (!$this->isRecordData($item)) {
                    array_walk($item, $addDimensions);

                    return;
                }

                if ($layerCount < 4 || $workspace !== null) {
                    $item = [(string)$workspace => $item];
                }

                if ($layerCount < 3 || $language !== null) {
                    $item = [(string)$language => $item];
                }
            };

            $addDimensions($data);
        } else {
            $data = [
                (string)$language => [
                    (string)$workspace => $data,
                ],
            ];
        }

        if ($remoteId !== null) {
            $data = [$remoteId => $data];
        }

        if ($table !== null) {
            $data = [$table => $data];
        }

        return $data;
    }

    /**
     * Prepares all operations in the request without executing them.
     *
     * @return list<array{0: RecordInstanceIdentifier, 1: ResultInterface}>
     */
    private function prepareOperations(): array
    {
        Context::setDryRun(true);

        try {
            return $this->handleOperations();
        } finally {
            Context::setDryRun(false);
        }
    }

    /**
     * Executes all operations in the request. An error in one operation doesn't affect the others, but if there is only
     * one operation, the exception is thrown.
     *
     * @return list<array{0: RecordInstanceIdentifier, 1: ResultInterface}>
     */
    protected function handleOperations(): array
    {
        $recordRepresentations = $this->createRecordRepresentations();

        $results = [];

        foreach ($recordRepresentations as $recordRepresentation) {
            $identifier = $recordRepresentation->getRecordInstanceIdentifier();

            try {
                $result = $this->handleOperation($recordRepresentation);
            } catch (\Throwable $throwable) {
                if ($throwable instanceof AbstractException) {
                    $throwable = OperationToRequestHandlerExceptionConverter::convert($throwable, $this->getRequest());
                }

                if (count($recordRepresentations) === 1) {
                    throw $throwable;
                }

                $result = $throwable instanceof AbstractRequestHandlerException
                    ? OperationResult::fromError($throwable->getCode(), $throwable->getMessage())
                    : OperationResult::fromError(500, ErrorUtility::logUnexpectedError($throwable));
            }

            $results[] = [$identifier, $result];
        }

        return $results;
    }

    /**
     * @param RecordRepresentation $recordRepresentation
     * @return ResultInterface
     */
    protected function handleOperation(RecordRepresentation $recordRepresentation): ResultInterface
    {
        $mappingRepository = GeneralUtility::makeInstance(RemoteIdMappingRepository::class);

        $identifier = $recordRepresentation->getRecordInstanceIdentifier();

        $this->executedOperation = null;

        try {
            $this->handleSingleOperation($recordRepresentation);
        } catch (StopRecordOperationException $exception) {
            return OperationResult::fromStopException(
                $exception,
                $mappingRepository->get($identifier->getRemoteIdWithAspects())
            );
        }

        if (!$this->executedOperation instanceof AbstractRecordOperation) {
            throw new \LogicException(static::class . '::handleSingleOperation() must use execute().', 1798624802);
        }

        $uid = $mappingRepository->get($identifier->getRemoteIdWithAspects());

        return $this->isDryRun
            ? DryRunResult::fromOperation($this->executedOperation, $uid)
            : OperationResult::fromOperation($this->executedOperation, $uid);
    }

    /**
     * @return RecordRepresentation[]
     */
    private function createRecordRepresentations(): array
    {
        $recordRepresentations = [];

        foreach ($this->data as $table => $tableData) {
            foreach ($tableData as $remoteId => $remoteIdData) {
                foreach ($remoteIdData as $language => $languageData) {
                    foreach ($languageData as $workspace => $data) {
                        $recordRepresentations[] = new RecordRepresentation(
                            $data,
                            new RecordInstanceIdentifier(
                                (string)$table,
                                (string)$remoteId,
                                (string)$language,
                                (string)$workspace
                            )
                        );
                    }
                }
            }
        }

        return $recordRepresentations;
    }

    /**
     * @return array
     */
    protected function parseRequestBody(): array
    {
        $body = '';

        if ($this->getRequest()->getBody() instanceof StreamInterface) {
            $this->getRequest()->getBody()->rewind();

            $body = $this->getRequest()->getBody()->getContents();
        }

        return $body === '' ? [] : $this->decodeJson($body);
    }

    /**
     * @param string $json
     * @return array
     * @throws InvalidArgumentException if the string isn't a JSON object or array.
     */
    private function decodeJson(string $json): array
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR) ?? [];
        } catch (\JsonException $exception) {
            throw new InvalidArgumentException('Invalid JSON: ' . $exception->getMessage(), $this->getRequest());
        }

        if (!is_array($data)) {
            throw new InvalidArgumentException('Invalid JSON: Expected an object.', $this->getRequest());
        }

        return $data;
    }
}
