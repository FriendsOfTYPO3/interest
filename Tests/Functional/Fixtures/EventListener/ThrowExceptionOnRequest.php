<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Fixtures\EventListener;

use FriendsOfTYPO3\Interest\Router\Event\HttpRequestRouterHandleByEvent;

/**
 * Throws an unexpected exception if the request has the header "Interest-Test-Exception".
 */
class ThrowExceptionOnRequest
{
    public function __invoke(HttpRequestRouterHandleByEvent $event): void
    {
        if ($event->getRequest()->hasHeader('Interest-Test-Exception')) {
            throw new \LogicException($event->getRequest()->getHeaderLine('Interest-Test-Exception'), 1798624801);
        }
    }
}
