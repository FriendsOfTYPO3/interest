<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\Configuration;

use FriendsOfTYPO3\Interest\Configuration\ConfigurationProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class ConfigurationProviderTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        putenv('APP_INTEREST_ENTRY_POINT');

        parent::tearDown();
    }

    public static function entryPointDataProvider(): array
    {
        return [
            'missing setting' => [[], null, '/rest/'],
            'setting' => [['entryPoint' => 'api'], null, '/api/'],
            'setting with slashes' => [['entryPoint' => '/api/v1/'], null, '/api/v1/'],
            'environment variable' => [[], 'interestapi', '/interestapi/'],
            'environment variable overrides setting' => [['entryPoint' => 'api'], '/interestapi/', '/interestapi/'],
        ];
    }

    #[Test]
    #[DataProvider('entryPointDataProvider')]
    public function entryPointPathIsReadFromEnvironmentOrSetting(
        array $extensionConfiguration,
        ?string $environmentVariable,
        string $expected
    ): void {
        if ($environmentVariable !== null) {
            putenv('APP_INTEREST_ENTRY_POINT=' . $environmentVariable);
        }

        $extensionConfigurationMock = $this->createMock(ExtensionConfiguration::class);

        $extensionConfigurationMock
            ->method('get')
            ->willReturn($extensionConfiguration);

        GeneralUtility::addInstance(ExtensionConfiguration::class, $extensionConfigurationMock);

        self::assertSame($expected, (new ConfigurationProvider())->getEntryPointPath());
    }
}
