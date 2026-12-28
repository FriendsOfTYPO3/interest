<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Utility;

use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class TcaUtilityTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    #[Test]
    public function inlineRelationsIncludeRecordTypes(): void
    {
        $relations = TcaUtility::getInlineRelationsToTable('sys_file_reference');

        self::assertEqualsCanonicalizing(
            array_keys($GLOBALS['TCA']['tt_content']['types']),
            $relations['tt_content']['image']
        );

        self::assertEqualsCanonicalizing(
            array_keys($GLOBALS['TCA']['pages']['types']),
            $relations['pages']['media']
        );

        self::assertArrayNotHasKey('header', $relations['tt_content'], 'Field of another type');
    }

    #[Test]
    public function tableWithoutChildRecordsHasNoInlineRelations(): void
    {
        self::assertSame([], TcaUtility::getInlineRelationsToTable('be_groups'));
    }
}
