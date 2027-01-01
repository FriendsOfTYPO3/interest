<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\OpenApi;

use FriendsOfTYPO3\Interest\BackgroundProcessing\JobStatus;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Result\OperationStatus;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Describes the REST API in the OpenAPI format, with the tables and fields the current backend user can edit.
 *
 * @see https://spec.openapis.org/oas/v3.1.0
 */
#[Autoconfigure(public: true)]
class OpenApiFactory
{
    private const SCHEMA_PATH = '#/components/schemas/';

    public function __construct(
        private readonly TcaSchemaFactory $tcaSchemaFactory,
        private readonly FieldSchemaFactory $fieldSchemaFactory
    ) {
    }

    /**
     * @param string $serverUrl The URL of the entry point.
     * @return array<string, mixed>
     */
    public function create(string $serverUrl): array
    {
        $schemas = [];
        $titles = [];

        foreach ($this->tcaSchemaFactory->all() as $table => $schema) {
            if ($this->isTableEditable($schema)) {
                $schemas[$table] = $this->createTableSchema($schema);
                $titles[$table] = $this->translate($schema->getTitle(), $table);
            }
        }

        ksort($schemas);

        $paths = [];

        foreach (array_keys($schemas) as $table) {
            $paths['/' . $table . '/{remoteId}'] = $this->createTablePath($table, $titles[$table]);
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => $GLOBALS['TYPO3_CONF_VARS']['SYS']['sitename'] . ' - Interest REST API',
                'version' => '1.0.0',
            ],
            'servers' => [['url' => rtrim($serverUrl, '/')]],
            'security' => [['bearer' => []], ['basic' => []]],
            'paths' => [
                '/authenticate' => $this->createAuthenticatePath(),
                '/jobs/{job}' => $this->createJobPath(),
                '/' => $this->createBatchPath(array_keys($schemas)),
                ...$paths,
            ],
            'components' => [
                'securitySchemes' => [
                    'bearer' => ['type' => 'http', 'scheme' => 'bearer'],
                    'basic' => ['type' => 'http', 'scheme' => 'basic'],
                ],
                'parameters' => $this->createParameters(),
                'responses' => $this->createResponses(),
                'schemas' => $this->createCommonSchemas() + $schemas,
            ],
        ];
    }

    private function isTableEditable(TcaSchema $schema): bool
    {
        return $schema->getName() !== RemoteIdMappingRepository::TABLE_NAME
            && !$schema->hasCapability(TcaSchemaCapability::AccessReadOnly)
            && (
                !$schema->hasCapability(TcaSchemaCapability::AccessAdminOnly)
                || $this->getBackendUser()->isAdmin()
            )
            && $this->getBackendUser()->check('tables_modify', $schema->getName());
    }

    private function isFieldEditable(string $table, FieldTypeInterface $field): bool
    {
        return ($field->getConfiguration()['readOnly'] ?? false) !== true
            && (
                !$field->supportsAccessControl()
                || $this->getBackendUser()->check('non_exclude_fields', $table . ':' . $field->getName())
            );
    }

    /**
     * @param TcaSchema $schema
     * @return array<string, mixed>
     */
    private function createTableSchema(TcaSchema $schema): array
    {
        $properties = [
            'pid' => [
                '$ref' => self::SCHEMA_PATH . 'Relation',
                'description' => 'Remote ID of the page the record is on.',
            ],
        ];

        if ($schema->getName() === 'sys_file') {
            $properties += [
                'name' => ['type' => 'string', 'description' => 'The file name, including the file extension.'],
                'fileData' => ['type' => 'string', 'contentEncoding' => 'base64'],
                'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Download the file from this URL.'],
            ];
        }

        foreach ($schema->getFields() as $field) {
            $fieldSchema = $this->isFieldEditable($schema->getName(), $field)
                ? $this->fieldSchemaFactory->create($schema->getName(), $field)
                : null;

            if ($fieldSchema !== null) {
                $title = $this->translate($field->getLabel(), $field->getName());

                $properties += [$field->getName() => ['title' => $title] + $fieldSchema];
            }
        }

        return ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
    }

    /**
     * @param string $table
     * @param string $title
     * @return array<string, mixed>
     */
    private function createTablePath(string $table, string $title): array
    {
        $path = [
            'parameters' => array_map(
                static fn(string $name): array => ['$ref' => '#/components/parameters/' . $name],
                ['remoteId', 'language', 'workspace', 'dryRun', 'background']
            ),
        ];

        foreach (['post' => 'Create', 'put' => 'Update', 'patch' => 'Create or update'] as $method => $label) {
            $path[$method] = $this->createOperation($label . ' a record', $title)
                + $this->createRequestBody(['$ref' => self::SCHEMA_PATH . $table]);
        }

        $path['delete'] = $this->createOperation('Delete a record', $title);

        return $path;
    }

    /**
     * @param string[] $tables
     * @return array<string, mixed>
     */
    private function createBatchPath(array $tables): array
    {
        $properties = [];

        foreach ($tables as $table) {
            $properties[$table] = [
                'type' => 'object',
                'description' => 'Record data with remote IDs as keys.',
                'additionalProperties' => ['$ref' => self::SCHEMA_PATH . $table],
            ];
        }

        // An empty array would be encoded as a list.
        $data = ['type' => 'object', 'properties' => (object)$properties, 'additionalProperties' => false];

        $path = [
            'parameters' => [
                ['$ref' => '#/components/parameters/dryRun'],
                ['$ref' => '#/components/parameters/background'],
            ],
        ];

        foreach (['post' => 'Create', 'put' => 'Update', 'patch' => 'Create or update'] as $method => $label) {
            $path[$method] = $this->createOperation($label . ' multiple records', 'Batch requests')
                + $this->createRequestBody($data);
        }

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function createAuthenticatePath(): array
    {
        return [
            'post' => [
                'summary' => 'Get a bearer token',
                'tags' => ['Authentication'],
                'security' => [['basic' => []]],
                'responses' => [
                    '200' => $this->createResponse('The token', [
                        'type' => 'object',
                        'properties' => ['success' => ['type' => 'boolean'], 'token' => ['type' => 'string']],
                    ]),
                    '401' => ['$ref' => '#/components/responses/Error'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function createJobPath(): array
    {
        return [
            'get' => [
                'summary' => 'Get the status of a request that is processed in the background',
                'tags' => ['Background processing'],
                'parameters' => [
                    ['name' => 'job', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                ],
                'responses' => [
                    '200' => $this->createResponse('The status', [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean'],
                            'job' => ['type' => 'string'],
                            'status' => ['type' => 'string', 'enum' => array_column(JobStatus::cases(), 'value')],
                            'response' => [
                                'type' => 'object',
                                'properties' => [
                                    'statusCode' => ['type' => 'integer'],
                                    'body' => ['type' => 'object'],
                                ],
                            ],
                        ],
                    ]),
                    'default' => ['$ref' => '#/components/responses/Error'],
                ],
            ],
        ];
    }

    /**
     * @param string $summary
     * @param string $tag
     * @return array<string, mixed>
     */
    private function createOperation(string $summary, string $tag): array
    {
        return [
            'summary' => $summary,
            'tags' => [$tag],
            'responses' => [
                '200' => ['$ref' => '#/components/responses/Success'],
                '202' => ['$ref' => '#/components/responses/Queued'],
                '207' => ['$ref' => '#/components/responses/PartialSuccess'],
                'default' => ['$ref' => '#/components/responses/Error'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $dataSchema
     * @return array<string, mixed>
     */
    private function createRequestBody(array $dataSchema): array
    {
        return [
            'requestBody' => [
                'required' => true,
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['data'],
                            'properties' => ['data' => $dataSchema, 'metaData' => ['type' => 'object']],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param string $description
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function createResponse(string $description, array $schema): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => $schema]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function createResponses(): array
    {
        return [
            'Success' => $this->createResponse('Success', ['$ref' => self::SCHEMA_PATH . 'Response']),
            'Queued' => $this->createResponse('The request will be processed in the background', [
                'type' => 'object',
                'properties' => [
                    'success' => ['type' => 'boolean'],
                    'message' => ['type' => 'string'],
                    'job' => ['type' => 'string'],
                ],
            ]),
            'PartialSuccess' => $this->createResponse(
                'Some of the operations in a batch request failed',
                ['$ref' => self::SCHEMA_PATH . 'Response']
            ),
            'Error' => $this->createResponse('Error', [
                'type' => 'object',
                'properties' => ['success' => ['type' => 'boolean'], 'message' => ['type' => 'string']],
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function createParameters(): array
    {
        return [
            'remoteId' => [
                'name' => 'remoteId',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ],
            'language' => [
                'name' => 'language',
                'in' => 'query',
                'description' => 'RFC 1766/3066 string, e.g. "nb" or "sv-SE".',
                'schema' => ['type' => 'string'],
            ],
            'workspace' => [
                'name' => 'workspace',
                'in' => 'query',
                'description' => '"live", a workspace ID, or a workspace\'s API identifier.',
                'schema' => ['type' => 'string'],
            ],
            'dryRun' => [
                'name' => 'Interest-Dry-Run',
                'in' => 'header',
                'description' => 'Show the prepared data without saving anything.',
                'schema' => ['type' => 'boolean'],
            ],
            'background' => [
                'name' => 'Interest-Background',
                'in' => 'header',
                'description' => 'Process the request in the background.',
                'schema' => ['type' => 'boolean'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function createCommonSchemas(): array
    {
        return [
            'Relation' => [
                'description' => 'One or more remote IDs.',
                'type' => ['string', 'integer', 'array'],
                'items' => ['type' => ['string', 'integer']],
            ],
            'Response' => [
                'type' => 'object',
                'properties' => [
                    'success' => ['type' => 'boolean'],
                    'message' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => array_column(OperationStatus::cases(), 'value')],
                    'uid' => ['type' => 'integer'],
                    'waitingFor' => ['type' => 'string'],
                    'dryRun' => ['type' => 'boolean'],
                    'operation' => ['type' => 'string', 'enum' => ['create', 'update', 'delete']],
                    'data' => ['type' => 'object'],
                    'pendingRelations' => ['type' => 'object'],
                    'statuses' => ['type' => 'object'],
                    'total' => ['type' => 'integer'],
                    'successful' => ['type' => 'integer'],
                    'unsuccessful' => ['type' => 'integer'],
                ],
            ],
        ];
    }

    private function translate(string $label, string $fallback): string
    {
        $languageService = $GLOBALS['LANG'] ?? null;

        $translation = $languageService instanceof LanguageService ? $languageService->sL($label) : '';

        return $translation !== '' ? $translation : $fallback;
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
