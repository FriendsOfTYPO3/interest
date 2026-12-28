<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\Utility;

use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Tests\Unit\TcaSchemaTrait;
use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class TcaUtilityTest extends UnitTestCase
{
    use TcaSchemaTrait;

    protected bool $resetSingletonInstances = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTcaSchema([
            'tx_test' => [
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
            ],
            'tx_types' => [
                'ctrl' => [
                    'type' => 'type',
                ],
                'columns' => [
                    'type' => ['config' => ['type' => 'input']],
                    'shown' => ['config' => ['type' => 'group', 'allowed' => 'pages', 'maxitems' => 5]],
                    'hidden' => ['config' => ['type' => 'group', 'allowed' => 'pages', 'maxitems' => 5]],
                ],
                'types' => [
                    '1' => [
                        'showitem' => 'type,shown',
                    ],
                    'special' => [
                        'showitem' => 'type,shown',
                        'columnsOverrides' => [
                            'shown' => ['config' => ['maxitems' => 1]],
                            'hidden' => ['config' => ['maxitems' => 2]],
                        ],
                    ],
                ],
            ],
            'tx_notypes' => [
                'columns' => [
                    'field' => ['config' => ['type' => 'group', 'allowed' => 'pages', 'maxitems' => 5]],
                ],
                'types' => [
                    '0' => [
                        'showitem' => 'field',
                        'columnsOverrides' => [
                            'field' => ['config' => ['maxitems' => 3]],
                        ],
                    ],
                ],
            ],
            'tx_foreigntype' => [
                'ctrl' => [
                    'type' => 'parent:type',
                ],
                'columns' => [
                    'parent' => ['config' => ['type' => 'group', 'allowed' => 'tx_types']],
                ],
                'types' => [
                    '1' => ['showitem' => 'parent'],
                ],
            ],
        ]);

        GeneralUtility::setSingletonInstance(
            RemoteIdMappingRepository::class,
            $this->createMock(RemoteIdMappingRepository::class)
        );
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

    #[Test]
    public function hasRelationToMultipleTablesReturnsFalseForUnknownFields(): void
    {
        self::assertFalse(TcaUtility::hasRelationToMultipleTables('tx_test', 'unknown'));
        self::assertFalse(TcaUtility::hasRelationToMultipleTables('tx_unknown', 'unknown'));
    }

    public static function columnsOverridesDataProvider(): array
    {
        return [
            'no overrides' => ['tx_types', 'shown', ['type' => '1'], 5],
            'field in form' => ['tx_types', 'shown', ['type' => 'special'], 1],
            'field not in form' => ['tx_types', 'hidden', ['type' => 'special'], 2],
            'unknown record type' => ['tx_types', 'shown', ['type' => 'unknown'], 5],
            'table without record types' => ['tx_notypes', 'field', [], 3],
        ];
    }

    #[Test]
    #[DataProvider('columnsOverridesDataProvider')]
    public function columnsOverridesAreRespected(string $table, string $field, array $row, int $expected): void
    {
        $configuration = TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides($table, $field, $row);

        self::assertSame('group', $configuration['type']);
        self::assertSame($expected, $configuration['maxitems']);
    }

    #[Test]
    public function getTcaFieldConfigurationFailsForUnknownField(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1634895616563);

        TcaUtility::getTcaFieldConfigurationAndRespectColumnsOverrides('tx_test', 'unknown', []);
    }

    #[Test]
    public function getTypeFieldForTableReturnsTypeFromTca(): void
    {
        self::assertSame('type', TcaUtility::getTypeFieldForTable('tx_types'));
        self::assertSame('parent:type', TcaUtility::getTypeFieldForTable('tx_foreigntype'));
        self::assertNull(TcaUtility::getTypeFieldForTable('tx_notypes'));
        self::assertNull(TcaUtility::getTypeFieldForTable('tx_unknown'));
    }
}
