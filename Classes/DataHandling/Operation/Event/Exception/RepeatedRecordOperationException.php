<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Exception;

/**
 * Thrown if the record operation is identical to the previous one, so there is nothing to do.
 */
class RepeatedRecordOperationException extends StopRecordOperationException
{
}
