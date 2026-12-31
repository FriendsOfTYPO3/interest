<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\BackgroundProcessing;

enum JobStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Finished = 'finished';
}
