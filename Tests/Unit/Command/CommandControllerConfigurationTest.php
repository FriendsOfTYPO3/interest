<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\Command;

use FriendsOfTYPO3\Interest\Command\ClearRecordHashCommandController;
use FriendsOfTYPO3\Interest\Command\CreateCommandController;
use FriendsOfTYPO3\Interest\Command\DeleteCommandController;
use FriendsOfTYPO3\Interest\Command\PendingRelationsCommandController;
use FriendsOfTYPO3\Interest\Command\ReadCommandController;
use FriendsOfTYPO3\Interest\Command\UpdateCommandController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Verifies the command line interface of each command, i.e. the arguments and options users rely on.
 */
class CommandControllerConfigurationTest extends UnitTestCase
{
    private const RECORD_OPTIONS = ['data', 'metaData', 'batch', 'disableReferenceIndex'];

    private const RECEIVE_ARGUMENTS = [
        'endpoint' => true,
        'remoteId' => true,
        'language' => false,
        'workspace' => false,
    ];

    /**
     * @return array<string, array{class-string<Command>, array<string, bool>, string[]}>
     */
    public static function commandDataProvider(): array
    {
        return [
            'create' => [
                CreateCommandController::class,
                self::RECEIVE_ARGUMENTS,
                [...self::RECORD_OPTIONS, 'update'],
            ],
            'update' => [
                UpdateCommandController::class,
                self::RECEIVE_ARGUMENTS,
                [...self::RECORD_OPTIONS, 'create'],
            ],
            'delete' => [
                DeleteCommandController::class,
                [
                    'remoteId' => true,
                    'language' => false,
                    'workspace' => false,
                ],
                ['disableReferenceIndex'],
            ],
            'read' => [
                ReadCommandController::class,
                [],
                self::RECORD_OPTIONS,
            ],
            'clear hash' => [
                ClearRecordHashCommandController::class,
                ['remoteId' => false],
                ['contains'],
            ],
            'pending relations' => [
                PendingRelationsCommandController::class,
                [],
                ['resolve'],
            ],
        ];
    }

    /**
     * @param class-string<Command> $className
     * @param array<string, bool> $expectedArguments Argument names and whether they are required.
     * @param string[] $expectedOptions
     */
    #[Test]
    #[DataProvider('commandDataProvider')]
    public function commandHasExpectedArgumentsAndOptions(
        string $className,
        array $expectedArguments,
        array $expectedOptions
    ): void {
        $definition = (new $className('interest:test'))->getDefinition();

        $actualArguments = [];
        foreach ($definition->getArguments() as $argument) {
            $actualArguments[$argument->getName()] = $argument->isRequired();
        }

        self::assertSame($expectedArguments, $actualArguments, 'Arguments, in order, and whether they are required');

        $actualOptions = array_keys($definition->getOptions());

        sort($expectedOptions);
        sort($actualOptions);

        self::assertSame($expectedOptions, $actualOptions, 'Options');
    }

    #[Test]
    #[DataProvider('commandDataProvider')]
    public function commandHasDescription(string $className): void
    {
        self::assertNotSame('', (new $className('interest:test'))->getDescription());
    }
}
