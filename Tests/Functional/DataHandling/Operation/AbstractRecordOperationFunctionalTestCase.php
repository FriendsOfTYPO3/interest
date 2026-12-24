<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\DataHandling\Operation;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordInstanceIdentifier;
use FriendsOfTYPO3\Interest\Domain\Model\Dto\RecordRepresentation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Tests\Functional\SiteBasedTestTrait;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

abstract class AbstractRecordOperationFunctionalTestCase extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'en' => ['id' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8'],
        'de' => ['id' => 1, 'title' => 'German', 'locale' => 'de_DE.UTF-8'],
        'es' => ['id' => 2, 'title' => 'Spanish', 'locale' => 'es_ES.UTF-8'],
        'fr' => ['id' => 3, 'title' => 'French', 'locale' => 'fr_FR.UTF-8'],
    ];

    /**
     * @var array<non-empty-string>
     */
    protected array $testExtensionsToLoad = ['typo3conf/ext/interest'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/BackendUsers.csv');

        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Records.csv');

        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, '/'),
            [
                $this->buildDefaultLanguageConfiguration('en', '/'),
                $this->buildLanguageConfiguration('de', '/de/'),
                $this->buildLanguageConfiguration('es', '/es/'),
                $this->buildLanguageConfiguration('fr', '/fr/'),
            ]
        );

        $this->setUpBackendUser(1);

        $this->setUpFrontendRootPage(1);

        GeneralUtility::setIndpEnv('TYPO3_REQUEST_URL', 'http://www.example.com/');

        $languageServiceMock = $this->createMock(LanguageService::class);

        $languageServiceMock
            ->method('sL')
            ->willReturnArgument(0);

        $GLOBALS['LANG'] = $languageServiceMock;
    }

    /**
     * Creates a record and asserts that it was created.
     *
     * @param string $table
     * @param string $remoteId
     * @param array $data
     * @return int The UID of the created record.
     */
    protected function createRecord(string $table, string $remoteId, array $data): int
    {
        (new CreateRecordOperation(
            new RecordRepresentation(
                $data,
                new RecordInstanceIdentifier($table, $remoteId)
            )
        ))();

        $uid = (new RemoteIdMappingRepository())->get($remoteId);

        self::assertGreaterThan(0, $uid, 'Record "' . $remoteId . '" is created');

        return $uid;
    }

    /**
     * Returns a field value as stored in the database, e.g. "pages_4,tt_content_297" for a group field relating to
     * multiple tables.
     *
     * @param string $table
     * @param string $remoteId
     * @param string $field
     * @return string
     */
    protected function getFieldValue(string $table, string $remoteId, string $field): string
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return (string)$queryBuilder
            ->select($field)
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq(
                    'uid',
                    $queryBuilder->createNamedParameter(
                        (new RemoteIdMappingRepository())->get($remoteId),
                        Connection::PARAM_INT
                    )
                )
            )
            ->executeQuery()
            ->fetchOne();
    }
}
