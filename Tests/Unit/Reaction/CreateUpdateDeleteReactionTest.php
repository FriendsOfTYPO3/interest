<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\Reaction;

use FriendsOfTYPO3\Interest\Reaction\CreateUpdateDeleteReaction;
use FriendsOfTYPO3\Interest\RequestHandler\CreateOrUpdateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\CreateRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\DeleteRequestHandler;
use FriendsOfTYPO3\Interest\RequestHandler\UpdateRequestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Reactions\Model\ReactionInstruction;
use TYPO3\CMS\Reactions\Reaction\ReactionInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The tests are skipped if typo3/cms-reactions is not installed.
 */
#[RequiresMethod(ReactionInterface::class, 'react')]
class CreateUpdateDeleteReactionTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    public static function requestHandlerDataProvider(): array
    {
        return [
            'POST' => ['POST', CreateRequestHandler::class],
            'PUT' => ['PUT', UpdateRequestHandler::class],
            'PATCH' => ['PATCH', CreateOrUpdateRequestHandler::class],
            'DELETE' => ['DELETE', DeleteRequestHandler::class],
            'lowercase method' => ['patch', CreateOrUpdateRequestHandler::class],
        ];
    }

    /**
     * @param class-string $requestHandlerClassName
     */
    #[Test]
    #[DataProvider('requestHandlerDataProvider')]
    public function reactReturnsResponseFromRequestHandlerForMethod(
        string $method,
        string $requestHandlerClassName
    ): void {
        $response = $this->createMock(ResponseInterface::class);

        $requestHandler = $this->createMock($requestHandlerClassName);

        $requestHandler
            ->expects(self::once())
            ->method('handle')
            ->willReturn($response);

        GeneralUtility::addInstance($requestHandlerClassName, $requestHandler);

        self::assertSame($response, $this->react(['method' => $method]));
    }

    public static function invalidPayloadDataProvider(): array
    {
        return [
            'empty payload' => [[], 'Empty payload or JSON parse error.'],
            'no method' => [['table' => 'pages'], 'No method provided'],
            'unsupported method' => [['method' => 'GET'], 'Method not allowed.'],
        ];
    }

    #[Test]
    #[DataProvider('invalidPayloadDataProvider')]
    public function reactReturnsErrorResponseForInvalidPayload(array $payload, string $expectedMessage): void
    {
        $response = $this->react($payload);

        self::assertSame(405, $response->getStatusCode());
        self::assertSame(
            ['success' => false, 'message' => $expectedMessage],
            json_decode((string)$response->getBody(), true)
        );
    }

    protected function react(array $payload): ResponseInterface
    {
        $eventDispatcher = $this->createMock(EventDispatcher::class);

        $eventDispatcher
            ->method('dispatch')
            ->willReturnArgument(0);

        GeneralUtility::setSingletonInstance(EventDispatcher::class, $eventDispatcher);

        return (new CreateUpdateDeleteReaction())->react(
            new ServerRequest('http://www.example.com/typo3/reaction/70e05c6e-7025-4e87-932d-dc50ba50e121', 'POST'),
            $payload,
            new ReactionInstruction([])
        );
    }
}
