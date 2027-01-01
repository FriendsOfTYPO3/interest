<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Result;

/**
 * The result of a record operation in a request.
 */
interface ResultInterface
{
    public function isSuccess(): bool;

    /**
     * Returns the properties used in responses.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
