<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Updates;

use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Updates\RemovePendingRelationsWithEmptyRemoteIdUpdateWizard;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\NullOutput;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class RemovePendingRelationsWithEmptyRemoteIdUpdateWizardTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    #[Test]
    public function pendingRelationsWithEmptyRemoteIdAreRemoved(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(PendingRelationsRepository::TABLE_NAME);

        foreach (['', 'ExistingRemoteId', ''] as $index => $remoteId) {
            $connection->insert(
                PendingRelationsRepository::TABLE_NAME,
                ['remote_id' => $remoteId, 'table' => 'tt_content', 'field' => 'pages', 'record_uid' => $index + 1],
                ['table' => \Doctrine\DBAL\ParameterType::STRING]
            );
        }

        $updateWizard = GeneralUtility::makeInstance(RemovePendingRelationsWithEmptyRemoteIdUpdateWizard::class);
        $updateWizard->setOutput(new NullOutput());

        self::assertTrue($updateWizard->updateNecessary(), 'Update is necessary');
        self::assertTrue($updateWizard->executeUpdate(), 'Update is successful');
        self::assertFalse($updateWizard->updateNecessary(), 'Update is not necessary after update');

        self::assertSame(
            ['ExistingRemoteId'],
            $connection->select(['remote_id'], PendingRelationsRepository::TABLE_NAME)->fetchFirstColumn(),
            'Only pending relations with empty remote ID are removed'
        );
    }
}
