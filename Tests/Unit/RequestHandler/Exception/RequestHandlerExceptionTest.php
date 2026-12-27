<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\RequestHandler\Exception;

use FriendsOfTYPO3\Interest\RequestHandler\Exception\AbstractRequestHandlerException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\AccessRestrictedException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\ConflictException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\DataHandlerErrorException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\FileHandlingException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\IncompleteOperationException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\MissingArgumentException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\NotFoundException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\UnauthorizedAccessException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class RequestHandlerExceptionTest extends UnitTestCase
{
    /**
     * @param class-string<AbstractRequestHandlerException> $exceptionClass
     */
    #[Test]
    #[DataProvider('exceptionDataProvider')]
    public function exceptionContainsMessageStatusCodeAndRequest(string $exceptionClass, int $statusCode): void
    {
        $request = new Request('https://example.com/rest/pages/Page1', 'GET');

        $exception = new $exceptionClass('The message', $request);

        self::assertSame('The message', $exception->getMessage());
        self::assertSame($statusCode, $exception->getCode());
        self::assertSame($request, $exception->getRequest());
    }

    public static function exceptionDataProvider(): array
    {
        return [
            'access restricted' => [AccessRestrictedException::class, 403],
            'conflict' => [ConflictException::class, 409],
            'data handler error' => [DataHandlerErrorException::class, 400],
            'file handling' => [FileHandlingException::class, 400],
            'incomplete operation' => [IncompleteOperationException::class, 400],
            'invalid argument' => [InvalidArgumentException::class, 400],
            'missing argument' => [MissingArgumentException::class, 404],
            'not found' => [NotFoundException::class, 404],
            'unauthorized access' => [UnauthorizedAccessException::class, 401],
        ];
    }
}
