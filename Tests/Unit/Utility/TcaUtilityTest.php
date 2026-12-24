<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\Utility;

use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class TcaUtilityTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['TCA']['tx_test'] = [
            'columns' => [
                'single_table_group' => [
                    'config' => [
                        'type' => 'group',
                        'allowed' => 'pages',
                    ],
                ],
                'multiple_table_group' => [
                    'config' => [
                        'type' => 'group',
                        'allowed' => 'pages,tt_content',
                    ],
                ],
                'any_table_group' => [
                    'config' => [
                        'type' => 'group',
                        'allowed' => '*',
                    ],
                ],
                'select' => [
                    'config' => [
                        'type' => 'select',
                        'foreign_table' => 'pages',
                    ],
                ],
            ],
        ];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TCA']['tx_test']);

        parent::tearDown();
    }

    public static function hasRelationToMultipleTablesDataProvider(): array
    {
        return [
            'pid' => ['pid', false],
            'group with one table' => ['single_table_group', false],
            'group with multiple tables' => ['multiple_table_group', true],
            'group with any table' => ['any_table_group', true],
            'select' => ['select', false],
        ];
    }

    #[Test]
    #[DataProvider('hasRelationToMultipleTablesDataProvider')]
    public function hasRelationToMultipleTablesReturnsCorrectValue(string $field, bool $expected): void
    {
        self::assertSame($expected, TcaUtility::hasRelationToMultipleTables('tx_test', $field));
    }
}
