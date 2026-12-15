<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\AbstractRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\RelationSortingAsMetaData;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Frontend\PhpFrontend;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\FieldTypeFactory;
use TYPO3\CMS\Core\Schema\RecordTypeResolver;
use TYPO3\CMS\Core\Schema\RelationMapBuilder;
use TYPO3\CMS\Core\Schema\TcaSchemaBuilder;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class RelationSortingAsMetaDataTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private TcaSchemaFactory $tcaSchemaFactory;

    protected function setUp(): void
    {
        parent::setUp();

        $cacheMock = $this->createMock(PhpFrontend::class);
        $cacheMock->method('has')->with(self::isString())->willReturn(false);
        $this->tcaSchemaFactory = new TcaSchemaFactory(
            new TcaSchemaBuilder(
                new RelationMapBuilder($this->createMock(FlexFormTools::class)),
                new FieldTypeFactory(),
            ),
            '',
            $cacheMock
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();

        parent::tearDown();
    }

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

        $expectedFieldConfiguration = [
            'fieldWithNoMaxItems' => [
                'MM' => 'mmTableName',
            ],
            'fieldWithMaxItemsTwo' => [
                'MM' => 'mmTableName',
                'maxitems' => 2,
            ],
        ];

        foreach ([CreateRecordOperation::class, UpdateRecordOperation::class] as $operationClass) {
            GeneralUtility::addInstance(TcaSchemaFactory::class, $this->tcaSchemaFactory);

            $mockOperation = $this->createMock($operationClass);

            $mockOperation
                ->method('getTable')
                ->willReturn($tableName);

            $mockOperation
                ->method('getRemoteId')
                ->willReturn('remoteId');

            $event = new RecordOperationSetupEvent($mockOperation);

            $partialMockEventHandler = $this->createPartialMock(
                RelationSortingAsMetaData::class,
                ['getEvent', 'getTcaFieldConfigurationAndRespectColumnsOverrides']
            );

            $partialMockEventHandler
                ->method('getEvent')
                ->willReturn($event);

            $partialMockEventHandler
                ->method('getTcaFieldConfigurationAndRespectColumnsOverrides')
                ->willReturnCallback(
                    fn(AbstractRecordOperation $recordOperation, string $field)
                        => $GLOBALS['TCA'][$recordOperation->getTable()]['columns'][$field]['config']
                );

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
            // One BackendUtility::getTCAtypeValue() call per TCA column (four columns)
            for ($i = 0; $i < 4; $i++) {
                $this->addRecordTypeResolverDependencies();
            }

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
     * Prepares the instance that BackendUtility::getTCAtypeValue() fetches via
     * GeneralUtility::makeInstance(). TYPO3 v14.3.13 and later resolve the record
     * type through RecordTypeResolver, which needs constructor arguments, while
     * earlier v14 versions fetch TcaSchemaFactory directly.
     */
    protected function addRecordTypeResolverDependencies(): void
    {
        if (class_exists(RecordTypeResolver::class)) {
            GeneralUtility::addInstance(
                RecordTypeResolver::class,
                new RecordTypeResolver(
                    $this->tcaSchemaFactory,
                    $this->createMock(ConnectionPool::class),
                    new Context()
                )
            );

            return;
        }

        GeneralUtility::addInstance(TcaSchemaFactory::class, $this->tcaSchemaFactory);
    }

    /**
     * @param string $tableName
     */
    protected function setTcaConfiguration(string $tableName): void
    {
        $GLOBALS['TCA'][$tableName]['columns'] = [
            'fieldWithNoRelation' => [
                'config' => [],
            ],
            'fieldWithNoMaxItems' => [
                'config' => [
                    'MM' => 'mmTableName',
                ],
            ],
            'fieldWithMaxItemsOne' => [
                'config' => [
                    'MM' => 'mmTableName',
                    'maxitems' => 1,
                ],
            ],
            'fieldWithMaxItemsTwo' => [
                'config' => [
                    'MM' => 'mmTableName',
                    'maxitems' => 2,
                ],
            ],
        ];

        $this->tcaSchemaFactory->rebuild($GLOBALS['TCA']);
    }
}
