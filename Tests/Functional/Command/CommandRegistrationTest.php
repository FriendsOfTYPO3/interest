<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Command\ClearRecordHashCommandController;
use FriendsOfTYPO3\Interest\Command\CreateCommandController;
use FriendsOfTYPO3\Interest\Command\DeferredOperationsCommandController;
use FriendsOfTYPO3\Interest\Command\DeleteCommandController;
use FriendsOfTYPO3\Interest\Command\PendingRelationsCommandController;
use FriendsOfTYPO3\Interest\Command\PruneCommandController;
use FriendsOfTYPO3\Interest\Command\ReadCommandController;
use FriendsOfTYPO3\Interest\Command\UpdateCommandController;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class CommandRegistrationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    #[Test]
    public function commandsAreRegistered(): void
    {
        $commands = array_column($this->getCommandConfigurations(), 'serviceName', 'name');

        ksort($commands);

        self::assertSame(
            [
                'interest:clearhash' => ClearRecordHashCommandController::class,
                'interest:create' => CreateCommandController::class,
                'interest:deferred' => DeferredOperationsCommandController::class,
                'interest:delete' => DeleteCommandController::class,
                'interest:pendingrelations' => PendingRelationsCommandController::class,
                'interest:prune' => PruneCommandController::class,
                'interest:read' => ReadCommandController::class,
                'interest:update' => UpdateCommandController::class,
            ],
            $commands
        );
    }

    #[Test]
    public function commandsHaveDescriptionInCommandList(): void
    {
        foreach ($this->getCommandConfigurations() as $name => $configuration) {
            self::assertNotSame('', (string)$configuration['description'], $name);
        }
    }

    #[Test]
    public function onlyMaintenanceCommandsAreSchedulable(): void
    {
        self::assertEqualsCanonicalizing(
            ['interest:deferred', 'interest:prune'],
            array_keys(array_intersect_key(
                $this->get(CommandRegistry::class)->getSchedulableCommandsConfiguration(),
                $this->getCommandConfigurations()
            ))
        );
    }

    /**
     * @return array<string, array<string, mixed>> Configurations as used by the "list" command, keyed by command name.
     */
    protected function getCommandConfigurations(): array
    {
        return $this->get(CommandRegistry::class)->filter('interest');
    }
}
