<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use TYPO3\CMS\Core\Attribute\AsNonSchedulableCommand;

/**
 * Command for reading data from a record.
 */
#[AsCommand(
    name: 'interest:read',
    description: 'Read data from a record. NOT YET IMPLEMENTED'
)]
#[AsNonSchedulableCommand]
class ReadCommandController extends AbstractRecordCommandController
{
}
