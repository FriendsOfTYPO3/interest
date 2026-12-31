<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

class OpenApiRequestHandlerTest extends AbstractRecordRequestHandlerTestCase
{
    #[Test]
    public function tablesAndFieldsAreDescribed(): void
    {
        $description = $this->getDescription('admin:password');

        self::assertSame('3.1.0', $description['openapi']);
        self::assertSame([['url' => 'http://localhost/rest']], $description['servers']);
        self::assertSame(
            ['parameters', 'post', 'put', 'patch', 'delete'],
            array_keys($description['paths']['/tt_content/{remoteId}'])
        );

        $properties = $description['components']['schemas']['tt_content']['properties'];

        self::assertSame('Header', $properties['header']['title']);
        self::assertSame('string', $properties['header']['type']);
        self::assertContains('text', $properties['CType']['examples']);
        self::assertSame('#/components/schemas/Relation', $properties['image']['$ref']);
        self::assertSame('Remote IDs of records in sys_file_reference.', $properties['image']['description']);
        self::assertArrayHasKey('pid', $properties);
        self::assertArrayNotHasKey('sys_language_uid', $properties);
        self::assertSame(
            ['pid', 'name', 'fileData', 'url'],
            array_slice(array_keys($description['components']['schemas']['sys_file']['properties']), 0, 4)
        );
        self::assertArrayNotHasKey('tx_interest_remote_id_mapping', $description['components']['schemas']);
    }

    #[Test]
    public function allReferencesExist(): void
    {
        $description = $this->getDescription('admin:password');

        array_walk_recursive($description, static function (mixed $value, int|string $key) use ($description): void {
            if ($key !== '$ref') {
                return;
            }

            $target = $description;

            foreach (explode('/', substr($value, 2)) as $part) {
                self::assertArrayHasKey($part, $target, $value);

                $target = $target[$part];
            }
        });
    }

    #[Test]
    public function onlyTablesAndFieldsTheUserCanEditAreDescribed(): void
    {
        $schemas = $this->getDescription('editor:password')['components']['schemas'];

        self::assertArrayHasKey('pages', $schemas);
        self::assertArrayHasKey('title', $schemas['pages']['properties']);
        self::assertArrayNotHasKey('nav_title', $schemas['pages']['properties']);
        self::assertArrayNotHasKey('tt_content', $schemas);
    }

    #[Test]
    public function authenticationIsRequired(): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/rest/openapi.json'));

        self::assertSame(401, $response->getStatusCode());
        self::assertStringNotContainsString('tt_content', (string)$response->getBody());
    }

    private function getDescription(string $credentials): array
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/rest/openapi.json'))
                ->withHeader('Authorization', 'basic ' . base64_encode($credentials))
        );

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return json_decode((string)$response->getBody(), true);
    }
}
