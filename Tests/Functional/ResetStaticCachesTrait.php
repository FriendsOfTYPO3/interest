<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional;

use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;

/**
 * Resets the extension's static properties. The database and TCA are new for each test, so values cached by a previous
 * test would be wrong.
 */
trait ResetStaticCachesTrait
{
    protected function resetStaticCaches(): void
    {
        Context::setDisableReferenceIndex(false);

        foreach (['remoteToLocalIdCache', 'remoteIdToTableCache', 'unmappedMetaDataEntries'] as $propertyName) {
            (new \ReflectionProperty(RemoteIdMappingRepository::class, $propertyName))->setValue(null, []);
        }

        (new \ReflectionProperty(TcaUtility::class, 'inlineRelationsToTablesCache'))->setValue(null, null);
    }
}
