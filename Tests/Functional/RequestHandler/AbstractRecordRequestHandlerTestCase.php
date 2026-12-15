<?php

declare(strict_types=1);

namespace Pixelant\Interest\Tests\Functional\RequestHandler;

use Pixelant\Interest\Domain\Repository\RemoteIdMappingRepository;

abstract class AbstractRecordRequestHandlerTestCase extends AbstractRequestHandlerFunctionalTestCase
{
    private const BEARER_TOKEN = '0123456789abcdef0123456789abcdef';

    protected RemoteIdMappingRepository $mappingRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mappingRepository = new RemoteIdMappingRepository();

        $this
            ->getConnectionPool()
            ->getConnectionForTable('tx_interest_api_token')
            ->insert(
                'tx_interest_api_token',
                [
                    'be_user' => 1,
                    'token' => self::BEARER_TOKEN,
                ]
            );
    }

    /**
     * In version 2.x, basic authentication is only supported by the authenticate endpoint. Record requests must use
     * a bearer token.
     *
     * @return array
     */
    public static function requestAuthenticationDataProvider(): array
    {
        return [
            'admin user with bearer token' => [
                'testPage1',
                'Bearer ' . self::BEARER_TOKEN,
            ],
        ];
    }
}
