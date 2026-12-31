<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Authentication;

use FriendsOfTYPO3\Interest\Domain\Repository\TokenRepository;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\InvalidArgumentException;
use FriendsOfTYPO3\Interest\RequestHandler\Exception\UnauthorizedAccessException;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\LoginType;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class HttpBackendUserAuthentication extends BackendUserAuthentication
{
    /**
     * Check if user is authenticated.
     *
     * @return bool
     */
    public function isAuthenticated(): bool
    {
        return $this->getUserId() !== 0 && $this->getUserId() !== null;
    }

    /**
     * Returns the user's UID.
     *
     * @return int
     */
    public function getUserId(): int
    {
        return $this->user['uid'] ?? 0;
    }

    public function checkAuthentication(ServerRequestInterface $request): void
    {
        $this->authenticateBearerToken($request);

        if (!$this->isAuthenticated()) {
            // Check if the user is authenticated via basic HTTP authentication.
            parent::checkAuthentication($request);
        }

        if (!$this->isAuthenticated()) {
            return;
        }

        $this->initializeUserData();
    }

    /**
     * Become another backend user without credentials. Only for requests that have already been authenticated.
     *
     * @param int $uid
     * @return bool False if the user doesn't exist or is disabled.
     * @internal
     */
    public function authenticateByUid(int $uid): bool
    {
        $this->setBeUserByUid($uid);

        if (!$this->isAuthenticated()) {
            return false;
        }

        $this->initializeUserData();

        return true;
    }

    /**
     * Loads the user's configuration and permissions.
     */
    private function initializeUserData(): void
    {
        $this->unpack_uc();

        $this->fetchGroupData();
        $this->backendSetUC();

        $this->workspaceInit();
    }

    /**
     * Fetches login credentials from basic HTTP authentication header.
     *
     * @param ServerRequestInterface $request
     * @return array
     * @throws UnauthorizedAccessException
     * @throws InvalidArgumentException
     */
    public function getLoginFormData(ServerRequestInterface $request)
    {
        [$scheme, $authorizationData] = $this->resolveAuthorization($request);

        if ($scheme === null) {
            throw new UnauthorizedAccessException(
                'No authorization scheme provided.',
                $request
            );
        }

        if (strtolower($scheme) !== 'basic') {
            return $this->processLoginData([], $request);
        }

        $authorizationData = base64_decode($authorizationData ?? '', true);

        if ($authorizationData === false) {
            throw new UnauthorizedAccessException(
                'Authorization data couldn\'t be decoded. It must be Base64-encoded.',
                $request
            );
        }

        if (!str_contains($authorizationData, ':')) {
            throw new InvalidArgumentException(
                'Authorization data couldn\'t be decoded. Missing ":" separating username and password.',
                $request
            );
        }

        // Only the first colon is a separator. The password can contain colons.
        [$username, $password] = explode(':', $authorizationData, 2);

        $loginData = [
            'status' => LoginType::LOGIN->value,
            'uname'  => $username,
            'uident' => $password,
        ];

        return $this->processLoginData($loginData, $request);
    }

    /**
     * Authenticates a token provided in the request.
     *
     * @param ServerRequestInterface $request
     * @throws UnauthorizedAccessException
     */
    protected function authenticateBearerToken(ServerRequestInterface $request): void
    {
        [$scheme, $token] = $this->resolveAuthorization($request);

        if ($scheme === null || strtolower($scheme) !== 'bearer') {
            return;
        }

        if ($token === null) {
            throw new UnauthorizedAccessException(
                'No bearer token provided.',
                $request
            );
        }

        $backendUserId = GeneralUtility::makeInstance(TokenRepository::class)
            ->findBackendUserIdByToken($token);

        if ($backendUserId === 0) {
            throw new UnauthorizedAccessException(
                'Invalid or expired bearer token.',
                $request
            );
        }

        $this->setBeUserByUid($backendUserId);
    }

    /**
     * Returns the authentication service configuration with `BE_fetchUserIfNoSession` set to true.
     *
     * @return array
     */
    protected function getAuthServiceConfiguration(): array
    {
        $configuration = parent::getAuthServiceConfiguration();

        $configuration['BE_fetchUserIfNoSession'] = true;

        return $configuration;
    }

    /**
     * Returns the scheme and credentials in the authorization header, or null if they're missing.
     *
     * @param ServerRequestInterface $request
     * @return array{0: string|null, 1: string|null}
     * @throws UnauthorizedAccessException if there is no authorization header.
     */
    private function resolveAuthorization(ServerRequestInterface $request): array
    {
        $parts = GeneralUtility::trimExplode(' ', $this->resolveAuthorizationHeader($request), true);

        return [$parts[0] ?? null, $parts[1] ?? null];
    }

    /**
     * @param ServerRequestInterface $request
     * @return string
     * @throws UnauthorizedAccessException if no authorization scheme is provided.
     */
    protected function resolveAuthorizationHeader(ServerRequestInterface $request): string
    {
        return $request->getHeader('authorization')[0]
            ?? $request->getHeader('redirect_http_authorization')[0]
            ?? throw new UnauthorizedAccessException(
                'No authorization scheme provided.',
                $request
            );
    }
}
