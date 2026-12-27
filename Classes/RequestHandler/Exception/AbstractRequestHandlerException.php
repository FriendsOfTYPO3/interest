<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\RequestHandler\Exception;

use Psr\Http\Message\RequestInterface;

/**
 * Abstract class for handler exceptions. The exception code is the HTTP status code of the response.
 */
abstract class AbstractRequestHandlerException extends \RuntimeException
{
    protected const RESPONSE_CODE = 400;

    /**
     * @param string $message
     * @param RequestInterface $request
     */
    public function __construct(string $message, private readonly RequestInterface $request)
    {
        parent::__construct($message, static::RESPONSE_CODE);
    }

    /**
     * @return RequestInterface
     */
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
