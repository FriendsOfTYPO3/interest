<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Controller\Backend;

use FriendsOfTYPO3\Interest\Controller\Backend\ErrorsController;
use FriendsOfTYPO3\Interest\Controller\Backend\RemoteIdsController;
use FriendsOfTYPO3\Interest\Controller\Backend\WaitingController;
use FriendsOfTYPO3\Interest\Domain\Repository\JobRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\PendingRelationsRepository;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Tests\Functional\RequestHandler\AbstractRecordRequestHandlerTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * Tests the contents of the backend module.
 */
class ModuleTest extends AbstractRecordRequestHandlerTestCase
{
    protected array $coreExtensionsToLoad = ['typo3/cms-backend'];

    #[Test]
    public function remoteIdsAreListed(): void
    {
        $this->logIn(1);

        $html = $this->render('interest_remote_ids', RemoteIdsController::class);

        self::assertStringContainsString('<code>ContentElement</code>', $html);
        self::assertStringContainsString('<code>Dummy1234Page</code>', $html);
        self::assertStringContainsString('<option value="tt_content">', $html);
        self::assertStringNotContainsString('|||', $html, 'Language is not shown as a part of the remote ID');
        self::assertStringNotContainsString('LLL:', $html);
    }

    #[Test]
    public function manuallyCreatedRemoteIdIsMarked(): void
    {
        $this->logIn(1);

        $this
            ->getConnectionPool()
            ->getConnectionForTable(RemoteIdMappingRepository::TABLE_NAME)
            ->update(RemoteIdMappingRepository::TABLE_NAME, ['manual' => 0], ['manual' => 1]);

        self::assertStringNotContainsString(
            'Created manually',
            $this->render('interest_remote_ids', RemoteIdsController::class)
        );

        $this
            ->getConnectionPool()
            ->getConnectionForTable(RemoteIdMappingRepository::TABLE_NAME)
            ->update(RemoteIdMappingRepository::TABLE_NAME, ['manual' => 1], ['remote_id' => 'ContentElement']);

        self::assertStringContainsString(
            'title="This remote ID was created in the TYPO3 backend.">Created manually</span>',
            $this->render('interest_remote_ids', RemoteIdsController::class)
        );
    }

    #[Test]
    public function remoteIdsAreFiltered(): void
    {
        $this->logIn(1);

        $html = $this->render('interest_remote_ids', RemoteIdsController::class, ['searchTerm' => '1234']);

        self::assertStringContainsString('<code>Dummy1234Page</code>', $html);
        self::assertStringNotContainsString('<code>ContentElement</code>', $html);

        $html = $this->render('interest_remote_ids', RemoteIdsController::class, ['searchTerm' => '%']);

        self::assertStringContainsString('No remote IDs found.', $html);

        $html = $this->render('interest_remote_ids', RemoteIdsController::class, ['table' => 'tt_content']);

        self::assertStringContainsString('<code>ContentElement</code>', $html);
        self::assertStringNotContainsString('<code>Dummy1234Page</code>', $html);
    }

    #[Test]
    public function editorOnlySeesRemoteIdsOfAccessibleRecords(): void
    {
        $this->sendJsonRequest('POST', 'tt_content/Waiting', ['pid' => 'LaterPage', 'CType' => 'text']);

        $this->logIn(2);

        $html = $this->render('interest_remote_ids', RemoteIdsController::class);

        self::assertStringContainsString('Page</code>', $html);
        self::assertStringNotContainsString('<code>ContentElement</code>', $html);
        self::assertStringNotContainsString('tt_content', $html);

        self::assertStringNotContainsString(
            'LaterPage',
            $this->render('interest_waiting', WaitingController::class)
        );
    }

    #[Test]
    public function errorsAreOnlyAccessibleForAdministrators(): void
    {
        $moduleProvider = $this->get(ModuleProvider::class);

        self::assertTrue($moduleProvider->accessGranted('interest_errors', $this->logIn(1)));
        self::assertFalse($moduleProvider->accessGranted('interest_errors', $this->logIn(2)));
    }

    #[Test]
    public function waitingOperationsAndRelationsAreListed(): void
    {
        $this->sendJsonRequest('POST', 'tt_content/Waiting', ['pid' => 'LaterPage', 'CType' => 'text']);

        (new PendingRelationsRepository())->setSingle(
            'tt_content',
            'categories',
            $this->mappingRepository->get('ContentElement'),
            'LaterCategory'
        );

        $this->logIn(1);

        $html = $this->render('interest_waiting', WaitingController::class);

        self::assertStringContainsString('<code>LaterPage</code>', $html);
        self::assertStringContainsString('<code>Waiting</code>', $html);
        self::assertStringContainsString('<code>LaterCategory</code>', $html);
        self::assertStringContainsString('<td>categories</td>', $html);
        self::assertStringNotContainsString('LLL:', $html);
    }

    #[Test]
    public function errorsAreListed(): void
    {
        $this
            ->getConnectionPool()
            ->getConnectionForTable('tx_interest_log')
            ->bulkInsert(
                'tx_interest_log',
                [
                    [time(), 200, 'PUT', '/rest/pages/Successful', '', '', '', '{"success":true}'],
                    [time(), 404, 'PUT', '/rest/pages/<b>', '', '', '', '{"success":false,"message":"Missing"}'],
                ],
                [
                    'timestamp',
                    'status_code',
                    'method',
                    'uri',
                    'request_headers',
                    'request_body',
                    'response_headers',
                    'response_body',
                ]
            );

        $jobRepository = new JobRepository();

        $jobRepository->finish(
            $jobRepository->add([], 1),
            207,
            json_encode([
                'success' => false,
                'message' => '1 operations failed while 1 operations completed successfully.',
                'statuses' => [
                    'pages' => [
                        'A' => ['' => ['' => ['success' => true, 'status' => 'created']]],
                        'B' => ['en' => ['live' => ['success' => false, 'message' => 'Something is wrong']]],
                    ],
                ],
            ])
        );

        $this->logIn(1);

        $html = $this->render('interest_errors', ErrorsController::class);

        self::assertStringContainsString('<code>PUT /rest/pages/&lt;b&gt;</code>', $html);
        self::assertStringContainsString('<div>Missing</div>', $html);
        self::assertStringContainsString('<div>pages/B: Something is wrong</div>', $html);
        self::assertStringNotContainsString('pages/A', $html);
        self::assertStringNotContainsString('Successful', $html);
        self::assertStringContainsString('Logging is disabled', $html);
        self::assertStringNotContainsString('LLL:', $html);
    }

    private function logIn(int $uid): BackendUserAuthentication
    {
        $backendUser = $this->setUpBackendUser($uid);

        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        return $backendUser;
    }

    /**
     * @param string $moduleIdentifier
     * @param class-string $controllerClass
     * @param array<string, string> $parameters
     * @return string HTML
     */
    private function render(string $moduleIdentifier, string $controllerClass, array $parameters = []): string
    {
        $module = $this->get(ModuleProvider::class)->getModule($moduleIdentifier, null, false);

        $request = new ServerRequest('https://localhost/typo3' . $module->getPath(), 'POST');
        $request = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('module', $module)
            ->withAttribute(
                'route',
                new Route($module->getPath(), ['packageName' => 'friendsoftypo3/interest', 'module' => $module])
            )
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request))
            ->withParsedBody($parameters);

        $GLOBALS['TYPO3_REQUEST'] = $request;

        $html = (string)$this->get($controllerClass)->handleRequest($request)->getBody();

        unset($GLOBALS['TYPO3_REQUEST']);

        return $html;
    }
}
