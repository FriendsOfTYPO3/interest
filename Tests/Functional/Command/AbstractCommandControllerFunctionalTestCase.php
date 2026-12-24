<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Command;

use FriendsOfTYPO3\Interest\Context;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Tests\Functional\SiteBasedTestTrait;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Base class for command tests. Uses the same fixtures as the record request tests.
 */
abstract class AbstractCommandControllerFunctionalTestCase extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'en' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8'],
        'de' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF-8'],
    ];

    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    protected RemoteIdMappingRepository $mappingRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendGroups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Records.csv');

        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('en', '/'),
                $this->buildLanguageConfiguration('de', '/de/'),
            ]
        );

        // The commands authenticate the backend user already set in $GLOBALS['BE_USER'].
        $this->setUpBackendUser(1);

        $languageServiceMock = $this->createMock(LanguageService::class);

        $languageServiceMock
            ->method('sL')
            ->willReturnArgument(0);

        $GLOBALS['LANG'] = $languageServiceMock;

        $this->resetRemoteIdMappingCaches();

        $this->mappingRepository = new RemoteIdMappingRepository();
    }

    /**
     * RemoteIdMappingRepository caches mappings in static properties, which would otherwise leak between tests, e.g.
     * a remote ID deleted in one test would appear to be missing in the next test.
     */
    protected function resetRemoteIdMappingCaches(): void
    {
        $reflection = new \ReflectionClass(RemoteIdMappingRepository::class);

        foreach (['remoteToLocalIdCache', 'remoteIdToTableCache', 'unmappedMetaDataEntries'] as $propertyName) {
            $reflection->getProperty($propertyName)->setValue(null, []);
        }
    }

    protected function tearDown(): void
    {
        Context::setDisableReferenceIndex(false);

        parent::tearDown();
    }

    /**
     * Returns a CommandTester for the command. The command is added to an application, which is needed to render
     * exceptions from failed operations.
     *
     * @param Command $command
     * @return CommandTester
     */
    protected function getCommandTester(Command $command): CommandTester
    {
        $command->setApplication(new Application());

        return new CommandTester($command);
    }

    /**
     * Returns the database row for a remote ID.
     *
     * @param string $table
     * @param string $remoteId
     * @return array|false
     */
    protected function getRecordByRemoteId(string $table, string $remoteId): array|false
    {
        $uid = $this->mappingRepository->get($remoteId);

        self::assertGreaterThan(0, $uid, 'Remote ID "' . $remoteId . '" is mapped to a record');

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid)))
            ->executeQuery()
            ->fetchAssociative();
    }
}
