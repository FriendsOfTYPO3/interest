<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\BackgroundProcessing;

/**
 * Tells the message queue to process a job.
 */
final readonly class ProcessJobMessage
{
    public function __construct(public string $jobIdentifier)
    {
    }
}
