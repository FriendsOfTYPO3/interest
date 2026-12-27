<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional;

use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Resets the extension's static properties before each functional test. The database and TCA are new for each test, so
 * values cached by a previous test would be wrong. Registered in Build/phpunit/FunctionalTests.xml.
 */
final class ResetStaticCachesExtension implements Extension, PreparationStartedSubscriber
{
    public function bootstrap(
        Configuration $configuration,
        Facade $facade,
        ParameterCollection $parameters
    ): void {
        $facade->registerSubscriber($this);
    }

    public function notify(PreparationStarted $event): void
    {
        Context::setDisableReferenceIndex(false);

        foreach (['remoteToLocalIdCache', 'remoteIdToTableCache', 'unmappedMetaDataEntries'] as $propertyName) {
            (new \ReflectionProperty(RemoteIdMappingRepository::class, $propertyName))->setValue(null, []);
        }

        (new \ReflectionProperty(TcaUtility::class, 'inlineRelationsToTablesCache'))->setValue(null, null);
    }
}
