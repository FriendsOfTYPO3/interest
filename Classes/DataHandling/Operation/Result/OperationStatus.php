<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\DataHandling\Operation\Result;

/**
 * What happened to a record.
 */
enum OperationStatus: string
{
    case Created = 'created';

    case Updated = 'updated';

    case Deleted = 'deleted';

    /**
     * The operation is identical to the previous one.
     */
    case Unchanged = 'unchanged';

    /**
     * The operation will be executed when another record has been created.
     */
    case Deferred = 'deferred';

    /**
     * An event handler stopped the operation for another reason.
     */
    case Skipped = 'skipped';

    case Failed = 'failed';
}
