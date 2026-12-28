<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\RelationSortingAsMetaData;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Tests\Unit\TcaSchemaTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class RelationSortingAsMetaDataTest extends UnitTestCase
{
    use TcaSchemaTrait;

    protected bool $resetSingletonInstances = true;

    #[Test]
    public function returnEarlyIfDeleteOperation(): void
    {
        $mockOperation = $this->createMock(DeleteRecordOperation::class);

        $mockOperation
            ->expects(self::never())
            ->method('getRemoteId');

        $partialMockEventHandler = $this->createPartialMock(
            RelationSortingAsMetaData::class,
            ['getSortedMmRelationFieldConfigurations']
        );

        $partialMockEventHandler
            ->expects(self::never())
            ->method('getSortedMmRelationFieldConfigurations');

        $event = new RecordOperationSetupEvent($mockOperation);

        $partialMockEventHandler($event);
    }

    #[Test]
    public function returnEarlyIfNoMmFieldConfigurations(): void
    {
        foreach ([CreateRecordOperation::class, UpdateRecordOperation::class] as $operationClass) {
            $mockOperation = $this->createMock($operationClass);

            $mockOperation
                ->expects(self::never())
                ->method('getRemoteId');

            $partialMockEventHandler = $this->createPartialMock(
                RelationSortingAsMetaData::class,
                ['getSortedMmRelationFieldConfigurations', 'addSortingIntentToMetaData']
            );

            $partialMockEventHandler
                ->expects(self::once())
                ->method('getSortedMmRelationFieldConfigurations')
                ->willReturn([]);

            $partialMockEventHandler
                ->expects(self::never())
                ->method('addSortingIntentToMetaData');

            $event = new RecordOperationSetupEvent($mockOperation);

            $partialMockEventHandler($event);
        }
    }

    #[Test]
    public function getSortedMmRelationFieldConfigurationsReturnsEmptyWhenNoColumns(): void
    {
        $tableName = 'tablename';

        $this->setUpTcaSchema([$tableName => []]);

        foreach ([CreateRecordOperation::class, UpdateRecordOperation::class] as $operationClass) {
            $mockOperation = $this->createMock($operationClass);

            $mockOperation
                ->expects(self::once())
                ->method('getTable')
                ->willReturn($tableName);

            $event = new RecordOperationSetupEvent($mockOperation);

            $partialMockEventHandler = $this->createPartialMock(
                RelationSortingAsMetaData::class,
                ['getEvent']
            );

            $partialMockEventHandler
                ->method('getEvent')
                ->willReturn($event);

            $fieldConfigurations = $partialMockEventHandler->getSortedMmRelationFieldConfigurations();

            self::assertEquals([], $fieldConfigurations);
        }
    }

    #[Test]
    public function getSortedMmRelationFieldConfigurationsReturnsCorrectData(): void
    {
        $tableName = 'tablename';

        $this->setTcaConfiguration($tableName);

        GeneralUtility::setSingletonInstance(
            RemoteIdMappingRepository::class,
            $this->createMock(RemoteIdMappingRepository::class)
        );

        $expectedFieldConfiguration = [
            'fieldWithNoMaxItems' => [
                'type' => 'group',
                'MM' => 'mmTableName',
            ],
            'fieldWithMaxItemsTwo' => [
                'type' => 'group',
                'MM' => 'mmTableName',
                'maxitems' => 2,
            ],
        ];

        foreach ([CreateRecordOperation::class, UpdateRecordOperation::class] as $operationClass) {
            $mockOperation = $this->createMock($operationClass);

            $mockOperation
                ->method('getTable')
                ->willReturn($tableName);

            $mockOperation
                ->method('getRemoteId')
                ->willReturn('remoteId');

            $event = new RecordOperationSetupEvent($mockOperation);

            $partialMockEventHandler = $this->createPartialMock(RelationSortingAsMetaData::class, ['getEvent']);

            $partialMockEventHandler
                ->method('getEvent')
                ->willReturn($event);

            $fieldConfigurations = $partialMockEventHandler->getSortedMmRelationFieldConfigurations();

            self::assertEquals($expectedFieldConfiguration, $fieldConfigurations);
        }
    }

    #[Test]
    public function addSortingIntentToMetaDataSetsCorrectMetaData(): void
    {
        $tableName = 'tablename';

        $this->setTcaConfiguration($tableName);

        $dataForDataHandler = [
            'fieldWithNoRelation' => 'fieldWithNoRelationValue',
            'fieldWithNoMaxItems' => [
                'fieldWithNoMaxItemsRelation1',
                'fieldWithNoMaxItemsRelation2' ,
                'fieldWithNoMaxItemsRelation3',
            ],
            'fieldWithMaxItemsOne' => 'fieldWithMaxItemsOneValue',
            'fieldWithMaxItemsTwo' => 'fieldWithMaxItemsTwoRelation1,fieldWithMaxItemsTwoRelation2',
        ];

        $expectedSortingIntents = [
            'fieldWithNoMaxItems' => [
                'fieldWithNoMaxItemsRelation1',
                'fieldWithNoMaxItemsRelation2' ,
                'fieldWithNoMaxItemsRelation3',
            ],
            'fieldWithMaxItemsTwo' => [
                'fieldWithMaxItemsTwoRelation1',
                'fieldWithMaxItemsTwoRelation2',
            ],
        ];

        foreach ([CreateRecordOperation::class, UpdateRecordOperation::class] as $operationClass) {
            $mockRepository = $this->createMock(RemoteIdMappingRepository::class);

            $mockRepository
                ->expects(self::once())
                ->method('setMetaDataValue')
                ->with(
                    'remoteId',
                    RelationSortingAsMetaData::class,
                    $expectedSortingIntents
                );

            GeneralUtility::setSingletonInstance(RemoteIdMappingRepository::class, $mockRepository);

            $mockOperation = $this->createMock($operationClass);

            $mockOperation
                ->method('getTable')
                ->willReturn($tableName);

            $mockOperation
                ->method('getRemoteId')
                ->willReturn('remoteId');

            $mockOperation
                ->method('getDataForDataHandler')
                ->willReturn($dataForDataHandler);

            $event = new RecordOperationSetupEvent($mockOperation);

            (new RelationSortingAsMetaData())($event);
        }
    }

    /**
     * @param string $tableName
     */
    protected function setTcaConfiguration(string $tableName): void
    {
        $this->setUpTcaSchema([
            $tableName => [
                'columns' => [
                    'fieldWithNoRelation' => [
                        'config' => [
                            'type' => 'input',
                        ],
                    ],
                    'fieldWithNoMaxItems' => [
                        'config' => [
                            'type' => 'group',
                            'MM' => 'mmTableName',
                        ],
                    ],
                    'fieldWithMaxItemsOne' => [
                        'config' => [
                            'type' => 'group',
                            'MM' => 'mmTableName',
                            'maxitems' => 1,
                        ],
                    ],
                    'fieldWithMaxItemsTwo' => [
                        'config' => [
                            'type' => 'group',
                            'MM' => 'mmTableName',
                            'maxitems' => 2,
                        ],
                    ],
                ],
            ],
        ]);
    }
}
