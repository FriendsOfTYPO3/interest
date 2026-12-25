<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\FixSortingPositionsOnRemoteRelationRecords;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationInvocationEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class FixSortingPositionsOnRemoteRelationRecordsTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetSingletonInstances = true;
    }

    #[Test]
    #[DataProvider('invokingGeneratesCorrectSortingDataDataProvider')]
    public function invokingGeneratesCorrectSortingData(
        array $localRecordData,
        array $mmFieldConfiguration,
        array $foreignSideOrderReturns,
        array $persistDataArgument
    ): void {
        $mappingRepositoryMock = $this->createMock(RemoteIdMappingRepository::class);

        GeneralUtility::setSingletonInstance(RemoteIdMappingRepository::class, $mappingRepositoryMock);

        $recordOperationMock = $this
            ->getMockBuilder(UpdateRecordOperation::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setDataForDataHandler', 'getDataForDataHandler', 'isSuccessful'])
            ->getMock();

        $recordOperationMock
            ->method('getDataForDataHandler')
            ->willReturn($localRecordData);

        $recordOperationMock
            ->method('isSuccessful')
            ->willReturn(true);

        $event = new RecordOperationInvocationEvent($recordOperationMock);

        $subjectMock = $this
            ->getMockBuilder(FixSortingPositionsOnRemoteRelationRecords::class)
            ->onlyMethods(['getMmFieldConfigurations', 'orderOnForeignSideOfRelation', 'persistData'])
            ->getMock();

        $subjectMock
            ->method('getMmFieldConfigurations')
            ->willReturn($mmFieldConfiguration);

        $subjectMock
            ->method('orderOnForeignSideOfRelation')
            ->willReturnOnConsecutiveCalls(... $foreignSideOrderReturns);

        $subjectMock
            ->expects(self::once())
            ->method('persistData')
            ->with($persistDataArgument);

        $subjectMock->__invoke($event);
    }

    public static function invokingGeneratesCorrectSortingDataDataProvider(): array
    {
        return [
            'Single group' => [
                [
                    'fieldName' => [99],
                ],
                [
                    'fieldName' => [
                        'type' => 'group',
                        'allowed' => 'foreignTableName',
                    ],
                ],
                [
                    [
                        'foreignTableName' => [
                            '99' => [
                                'fieldName' => [1, 2, 3, 4, 5],
                            ],
                        ],
                    ],
                ],
                [
                    'foreignTableName' => [
                        '99' => [
                            'fieldName' => [1, 2, 3, 4, 5],
                        ],
                    ],
                ],
            ],
            'Double group' => [
                [
                    'fieldName' => [98, 99],
                ],
                [
                    'fieldName' => [
                        'type' => 'group',
                        'allowed' => 'foreignTableName',
                    ],
                ],
                [
                    [
                        'foreignTableName' => [
                            '98' => [
                                'fieldName' => [1, 2, 3, 4, 5],
                            ],
                        ],
                    ],
                    [
                        'foreignTableName' => [
                            '99' => [
                                'fieldName' => [6, 7, 8],
                            ],
                        ],
                    ],
                ],
                [
                    'foreignTableName' => [
                        '98' => [
                            'fieldName' => [1, 2, 3, 4, 5],
                        ],
                        '99' => [
                            'fieldName' => [6, 7, 8],
                        ],
                    ],
                ],
            ],
            'Single inline' => [
                [
                    'fieldName' => [99],
                ],
                [
                    'fieldName' => [
                        'type' => 'inline',
                        'foreign_table' => 'foreignTableName',
                    ],
                ],
                [
                    [
                        'foreignTableName' => [
                            '99' => [
                                'fieldName' => [1, 2, 3, 4, 5],
                            ],
                        ],
                    ],
                ],
                [
                    'foreignTableName' => [
                        '99' => [
                            'fieldName' => [1, 2, 3, 4, 5],
                        ],
                    ],
                ],
            ],
            'Double inline' => [
                [
                    'fieldName' => [98, 99],
                ],
                [
                    'fieldName' => [
                        'type' => 'inline',
                        'foreign_table' => 'foreignTableName',
                    ],
                ],
                [
                    [
                        'foreignTableName' => [
                            '98' => [
                                'fieldName' => [1, 2, 3, 4, 5],
                            ],
                        ],
                    ],
                    [
                        'foreignTableName' => [
                            '99' => [
                                'fieldName' => [6, 7, 8],
                            ],
                        ],
                    ],
                ],
                [
                    'foreignTableName' => [
                        '98' => [
                            'fieldName' => [1, 2, 3, 4, 5],
                        ],
                        '99' => [
                            'fieldName' => [6, 7, 8],
                        ],
                    ],
                ],
            ],
        ];
    }

    #[Test]
    public function relationsToMultipleTablesAreOrderedWithTheirOwnTable(): void
    {
        $mappingRepositoryMock = $this->createMock(RemoteIdMappingRepository::class);

        GeneralUtility::setSingletonInstance(RemoteIdMappingRepository::class, $mappingRepositoryMock);

        $recordOperationMock = $this
            ->getMockBuilder(UpdateRecordOperation::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getDataForDataHandler', 'isSuccessful'])
            ->getMock();

        $recordOperationMock
            ->method('getDataForDataHandler')
            ->willReturn(['fieldName' => ['tt_content_98', 'pages_99', 'tx_my_table_100']]);

        $recordOperationMock
            ->method('isSuccessful')
            ->willReturn(true);

        $subjectMock = $this
            ->getMockBuilder(FixSortingPositionsOnRemoteRelationRecords::class)
            ->onlyMethods(['getMmFieldConfigurations', 'orderOnForeignSideOfRelation', 'persistData'])
            ->getMock();

        $subjectMock
            ->method('getMmFieldConfigurations')
            ->willReturn(['fieldName' => ['type' => 'group', 'allowed' => '*']]);

        $orderedRelations = [];

        $subjectMock
            ->expects(self::exactly(3))
            ->method('orderOnForeignSideOfRelation')
            ->willReturnCallback(function (string $table, int $relationId) use (&$orderedRelations): array {
                $orderedRelations[] = [$table, $relationId];

                return [];
            });

        $subjectMock
            ->expects(self::never())
            ->method('persistData');

        $subjectMock->__invoke(new RecordOperationInvocationEvent($recordOperationMock));

        self::assertSame([['tt_content', 98], ['pages', 99], ['tx_my_table', 100]], $orderedRelations);
    }

    #[Test]
    #[DataProvider('findOrderingIntentContainingRemoteIdDataProvider')]
    public function findOrderingIntentContainingRemoteIdReturnsMatchingField(
        array $orderingIntents,
        string $remoteId,
        ?array $expected
    ): void {
        $subject = new class () extends FixSortingPositionsOnRemoteRelationRecords {
            public function callFindOrderingIntentContainingRemoteId(array $orderingIntents, string $remoteId): ?array
            {
                return $this->findOrderingIntentContainingRemoteId($orderingIntents, $remoteId);
            }
        };

        self::assertSame($expected, $subject->callFindOrderingIntentContainingRemoteId($orderingIntents, $remoteId));
    }

    public static function findOrderingIntentContainingRemoteIdDataProvider(): array
    {
        $orderingIntents = [
            'firstField' => ['remoteId1', 'remoteId2'],
            'secondField' => ['remoteId3'],
        ];

        return [
            'remote ID in first field' => [
                $orderingIntents,
                'remoteId2',
                ['firstField', ['remoteId1', 'remoteId2']],
            ],
            'remote ID in last field' => [
                $orderingIntents,
                'remoteId3',
                ['secondField', ['remoteId3']],
            ],
            'remote ID in no field' => [
                $orderingIntents,
                'remoteId4',
                null,
            ],
            'no ordering intents' => [
                [],
                'remoteId1',
                null,
            ],
        ];
    }
}
