<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Updates;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\DeferredRecordOperationRepository;
use FriendsOfTYPO3\Interest\Tests\Functional\SiteBasedTestTrait;
use FriendsOfTYPO3\Interest\Updates\ReNamespaceDeferredOperationsUpdateWizard;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\NullOutput;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class ReNamespaceDeferredOperationsUpdateWizardTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'en' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8'],
    ];

    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->getConnectionPool()->getConnectionForTable(DeferredRecordOperationRepository::TABLE_NAME);

        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::markTestSkipped(
                'The old serialization format contains null bytes, which PostgreSQL can\'t store in text columns.'
            );
        }

        $this->importCSVDataSet(__DIR__ . '/Fixtures/DeferredOperations.csv');

        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('en', '/'),
            ]
        );
    }

    #[Test]
    public function deferredOperationsAreReNamespacedAndUpdatedTest(): void
    {
        $updateWizard = GeneralUtility::makeInstance(ReNamespaceDeferredOperationsUpdateWizard::class);

        $updateWizard->setOutput(new NullOutput());

        self::assertTrue($updateWizard->updateNecessary());

        self::assertTrue($updateWizard->executeUpdate());

        $deferredOperationsRepository = GeneralUtility::makeInstance(DeferredRecordOperationRepository::class);

        $deferredOperations = $deferredOperationsRepository->get('dependentRemoteId');

        foreach ($deferredOperations as $row) {
            $row['class'] = CreateRecordOperation::class;

            $arguments = $row['arguments'];

            self::assertTrue(
                $arguments[0] instanceof RecordRepresentation,
                'Deferred operation is RecordRepresentation.'
            );

            self::assertTrue(
                $arguments[0]->getRecordInstanceIdentifier() instanceof RecordInstanceIdentifier,
                'Deferred operation has RecordInstanceIdentifier.'
            );

            self::assertEquals(
                [
                    'title' => 'page title',
                ],
                $arguments[0]->getData()
            );

            self::assertEquals(
                'pages',
                $arguments[0]->getRecordInstanceIdentifier()->getTable()
            );

            self::assertEquals(
                'myRemoteId',
                $arguments[0]->getRecordInstanceIdentifier()->getRemoteId()
            );

            self::assertEquals(
                'en-US',
                $arguments[0]->getRecordInstanceIdentifier()->getLanguage()->getLocale()->getName()
            );

            self::assertEquals(
                0,
                $arguments[0]->getRecordInstanceIdentifier()->getUid()
            );
        }
    }
}
