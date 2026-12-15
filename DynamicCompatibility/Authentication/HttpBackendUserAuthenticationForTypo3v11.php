<?php

declare(strict_types=1);

namespace Pixelant\Interest\Authentication;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\ServerRequestFactory;

class HttpBackendUserAuthenticationForTypo3v11 extends AbstractHttpBackendUserAuthentication
{
    /**
     * The request passed to checkAuthentication(). TYPO3 v11 calls getLoginFormData() without arguments, and
     * $GLOBALS['TYPO3_REQUEST'] is not necessarily set when the interest middleware authenticates the user.
     *
     * @var ServerRequestInterface|null
     */
    private ?ServerRequestInterface $authenticationRequest = null;

    /**
     * Fetches login credentials from basic HTTP authentication header.
     *
     * @return array
     */
    public function getLoginFormData()
    {
        return $this->internalGetLoginFormData(
            $this->authenticationRequest
            ?? $GLOBALS['TYPO3_REQUEST']
            ?? ServerRequestFactory::fromGlobals()
        );
    }

    public function checkAuthentication(ServerRequestInterface $request = null)
    {
        $this->authenticationRequest = $request ?? $GLOBALS['TYPO3_REQUEST'] ?? ServerRequestFactory::fromGlobals();

        $this->checkAuthenticationImplementation($this->authenticationRequest);
    }
}
