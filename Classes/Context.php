<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest;

class Context
{
    /**
     * @var bool
     */
    protected static bool $disableReferenceIndex = false;

    /**
     * @var bool
     */
    protected static bool $dryRun = false;

    /**
     * @return bool
     */
    public static function isDisableReferenceIndex(): bool
    {
        return self::$disableReferenceIndex;
    }

    /**
     * @param bool $updateReferenceIndex
     */
    public static function setDisableReferenceIndex(bool $updateReferenceIndex): void
    {
        self::$disableReferenceIndex = $updateReferenceIndex;
    }

    /**
     * Returns true if operations are only prepared, not executed. Event handlers must not save or change anything.
     *
     * @return bool
     */
    public static function isDryRun(): bool
    {
        return self::$dryRun;
    }

    /**
     * @param bool $dryRun
     * @internal
     */
    public static function setDryRun(bool $dryRun): void
    {
        self::$dryRun = $dryRun;
    }
}
