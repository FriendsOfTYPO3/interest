<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\Router;

use FriendsOfTYPO3\Interest\Router\HttpRequestRouter;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class HttpRequestRouterExceptionTraceTest extends UnitTestCase
{
    #[Test]
    public function traceContainsEachExceptionInTheChainOnce(): void
    {
        $innerException = new \RuntimeException('Inner exception');
        $middleException = new \RuntimeException('Middle exception', 0, $innerException);
        $outerException = new \RuntimeException('Outer exception', 0, $middleException);

        $trace = $this->generateExceptionTrace($outerException);

        self::assertSame(['Outer exception', 'Middle exception', 'Inner exception'], array_keys($trace));

        foreach ([$outerException, $middleException, $innerException] as $exception) {
            self::assertSame(
                [
                    [
                        'file' => $exception->getFile(),
                        'line' => $exception->getLine(),
                    ],
                    $exception->getTrace(),
                ],
                $trace[$exception->getMessage()],
                'Trace of "' . $exception->getMessage() . '" is its own'
            );
        }
    }

    #[Test]
    public function traceContainsSingleException(): void
    {
        $exception = new \RuntimeException('Single exception');

        self::assertSame(['Single exception'], array_keys($this->generateExceptionTrace($exception)));
    }

    /**
     * Calls the protected HttpRequestRouter::generateExceptionTrace().
     *
     * @return array<string, array>
     */
    protected function generateExceptionTrace(\Throwable $throwable): array
    {
        $router = new class () extends HttpRequestRouter {
            /**
             * @return array<string, array>
             */
            public static function callGenerateExceptionTrace(\Throwable $throwable): array
            {
                return static::generateExceptionTrace($throwable);
            }
        };

        return $router::callGenerateExceptionTrace($throwable);
    }
}
