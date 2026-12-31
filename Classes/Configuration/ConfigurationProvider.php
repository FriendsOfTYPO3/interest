<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Configuration;

use FriendsOfTYPO3\Interest\Workspace\WorkspaceResolver;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ConfigurationProvider implements SingletonInterface
{
    /**
     * @var array|null
     */
    protected ?array $settings = null;

    /**
     * @var array
     */
    protected array $extensionConfiguration;

    /**
     * Constructor. Initializes extension configuration and overrides values from environment.
     */
    public function __construct()
    {
        try {
            $this->extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class)
                ->get('interest');
        } catch (ExtensionConfigurationExtensionNotConfiguredException) {
            $this->extensionConfiguration = [];
        }

        $this->extensionConfiguration['entryPoint']
            = (string)$this->resolveValue('entryPoint', 'APP_INTEREST_ENTRY_POINT', 'rest');
        $this->extensionConfiguration['log'] = (int)$this->resolveValue('log', 'APP_INTEREST_LOG', 0);
        $this->extensionConfiguration['logMs'] = (int)$this->resolveValue('logMs', 'APP_INTEREST_LOG_MS', 0);
        $this->extensionConfiguration['logDays'] = (int)$this->resolveValue('logDays', 'APP_INTEREST_LOG_DAYS', 0);
        $this->extensionConfiguration['logCredentials'] = filter_var(
            $this->resolveValue('logCredentials', 'APP_INTEREST_LOG_CREDENTIALS', false),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    /**
     * Returns the value of an environment variable, or the extension configuration if it isn't set.
     *
     * @param string $key Key in the extension configuration.
     * @param string $environmentVariable
     * @param mixed $default
     * @return mixed
     */
    private function resolveValue(string $key, string $environmentVariable, mixed $default): mixed
    {
        $value = getenv($environmentVariable);

        return $value !== false ? $value : $this->extensionConfiguration[$key] ?? $default;
    }

    /**
     * @return array
     */
    public function getExtensionConfiguration(): array
    {
        return $this->extensionConfiguration;
    }

    /**
     * Returns the workspace to use if a request doesn't include one: "live", a workspace ID, or a workspace's API
     * identifier. The backend user's UserTS overrides the extension configuration.
     *
     * @return string
     */
    public function getDefaultWorkspace(): string
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        $userWorkspace = $backendUser instanceof BackendUserAuthentication
            ? (string)($backendUser->getTSConfig()['tx_interest.']['defaultWorkspace'] ?? '')
            : '';

        $defaultWorkspace = (string)(
            getenv('APP_INTEREST_DEFAULT_WORKSPACE') !== false
            ? getenv('APP_INTEREST_DEFAULT_WORKSPACE')
            : ($this->extensionConfiguration['defaultWorkspace'] ?? '')
        );

        foreach ([$userWorkspace, $defaultWorkspace] as $workspace) {
            $workspace = strtolower(trim($workspace));

            if ($workspace !== '') {
                return $workspace;
            }
        }

        return WorkspaceResolver::LIVE_WORKSPACE;
    }

    /**
     * Returns the URL path that REST requests start with, including leading and trailing slashes, e.g. "/rest/".
     *
     * @return string
     */
    public function getEntryPointPath(): string
    {
        return '/' . trim($this->extensionConfiguration['entryPoint'], '/') . '/';
    }

    /**
     * Returns true if logging is enabled.
     *
     * @return bool
     */
    public function isLoggingEnabled(): bool
    {
        return (bool)$this->extensionConfiguration['log'];
    }

    /**
     * Returns true if logging (of execution time) should be done in response headers.
     *
     * @return bool
     */
    public function isHeaderLoggingEnabled(): bool
    {
        return (bool)($this->extensionConfiguration['log'] & 1);
    }

    /**
     * Returns true if logging (of execution time, request, and response data) should be done in database.
     *
     * @return bool
     */
    public function isDatabaseLoggingEnabled(): bool
    {
        return (bool)($this->extensionConfiguration['log'] & 2);
    }

    /**
     * Returns true if credentials and tokens should be kept in the database log. If false, they must be redacted.
     *
     * @return bool
     */
    public function isCredentialLoggingEnabled(): bool
    {
        return $this->extensionConfiguration['logCredentials'];
    }

    /**
     * Returns the number of days to keep entries in the database log. Zero means that they are kept forever.
     *
     * @return int
     */
    public function getLogDays(): int
    {
        return max(0, $this->extensionConfiguration['logDays']);
    }

    /**
     * Returns the lower limit in execution time above which logging is enabled.
     *
     * @return int The number of milliseconds
     */
    public function getLoggingMinimumExecutionTime(): int
    {
        return $this->extensionConfiguration['logMs'];
    }

    /**
     * Returns true if logging is enabled and the supplied $milliseconds is higher or equal to the execution time limit.
     *
     * @param int $milliseconds
     * @return bool
     */
    public function isLoggingEnabledForExecutionTime(int $milliseconds): bool
    {
        return $this->isLoggingEnabled() && $milliseconds >= $this->getLoggingMinimumExecutionTime();
    }

    /**
     * Returns the settings read from UserTS.
     *
     * @return array
     */
    public function getSettings(): array
    {
        if ($this->settings === null) {
            $this->settings = $GLOBALS['BE_USER']->getTsConfig()['tx_interest.'] ?? [];
        }

        return $this->settings;
    }
}
