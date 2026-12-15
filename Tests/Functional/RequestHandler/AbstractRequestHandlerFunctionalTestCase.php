<?php

declare(strict_types=1);

namespace Pixelant\Interest\Tests\Functional\RequestHandler;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalResponse;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Base class for tests sending HTTP requests to the REST endpoint.
 */
abstract class AbstractRequestHandlerFunctionalTestCase extends FunctionalTestCase
{
    /**
     * @var array<non-empty-string>
     */
    protected array $testExtensionsToLoad = ['typo3conf/ext/interest'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/BackendGroups.csv');
        $this->importCSVDataSet(__DIR__ . '/../DataHandling/Operation/Fixtures/Records.csv');

        $this->writeSiteConfiguration();
    }

    /**
     * Copies the site configuration fixture into the test instance. The REST endpoint boots a frontend controller,
     * which requires a site. Frontend sub requests reset singletons, so the configuration must exist on disk.
     */
    protected function writeSiteConfiguration(): void
    {
        $siteConfigurationPath = Environment::getConfigPath() . '/sites/main/';

        GeneralUtility::mkdir_deep($siteConfigurationPath);

        copy(
            __DIR__ . '/../DataHandling/Operation/Fixtures/Sites/main/config.yaml',
            $siteConfigurationPath . 'config.yaml'
        );
    }

    /**
     * Returns the decoded JSON response body.
     *
     * @param InternalResponse $response
     * @return array
     */
    protected function getResponseData(InternalResponse $response): array
    {
        // The testing framework writes the body without rewinding the stream, so getContents() would return ''.
        $responseData = json_decode((string)$response->getBody(), true);

        self::assertIsArray($responseData, 'Response body is a JSON object');

        return $responseData;
    }
}
