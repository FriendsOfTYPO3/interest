<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit\DataHandling\Operation\Event\Handler;

use FriendsOfTYPO3\Interest\DataHandling\Operation\CreateRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\DeleteRecordOperation;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\InsertTranslationFields;
use FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent;
use FriendsOfTYPO3\Interest\DataHandling\Operation\UpdateRecordOperation;
use FriendsOfTYPO3\Interest\Domain\Repository\RemoteIdMappingRepository;
use FriendsOfTYPO3\Interest\Tests\Unit\TcaSchemaTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class InsertTranslationFieldsTest extends UnitTestCase
{
    use TcaSchemaTrait;

    protected bool $resetSingletonInstances = true;

    protected array $classNames = [
        CreateRecordOperation::class,
        DeleteRecordOperation::class,
        UpdateRecordOperation::class,
    ];

    #[Test]
    public function returnsEarlyIfLanguageIsNull(): void
    {
        foreach ($this->classNames as $className) {
            $mockOperation = $this->createMock($className);

            $mockOperation
                ->method('getLanguage')
                ->willReturn(null);

            $mockOperation
                ->expects(self::never())
                ->method('setDataFieldForDataHandler');

            $event = new RecordOperationSetupEvent($mockOperation);

            (new InsertTranslationFields())($event);
        }
    }

    #[Test]
    public function returnsEarlyIfLanguageIsZero(): void
    {
        foreach ($this->classNames as $className) {
            $mockLanguage = $this->createMock(SiteLanguage::class);

            $mockLanguage
                ->method('getLanguageId')
                ->willReturn(0);

            $mockOperation = $this->createMock($className);

            $mockOperation
                ->method('getLanguage')
                ->willReturn($mockLanguage);

            $mockOperation
                ->expects(self::never())
                ->method('setDataFieldForDataHandler');

            $event = new RecordOperationSetupEvent($mockOperation);

            (new InsertTranslationFields())($event);
        }
    }

    #[Test]
    public function returnsEarlyIfTableNotTranslatable(): void
    {
        foreach ($this->classNames as $className) {
            $mockOperation = $this->createMock($className);

            $mockOperation
                ->method('getLanguage')
                ->willReturn(null);

            $mockOperation
                ->method('getTable')
                ->willReturn('tablename');

            $mockOperation
                ->expects(self::never())
                ->method('setDataFieldForDataHandler');

            $event = new RecordOperationSetupEvent($mockOperation);

            (new InsertTranslationFields())($event);
        }
    }

    #[Test]
    public function returnsEarlyIfLanguageFieldIsSet(): void
    {
        foreach ($this->classNames as $className) {
            $mockOperation = $this->createMock($className);

            $mockOperation
                ->method('getLanguage')
                ->willReturn(null);

            $mockOperation
                ->method('getTable')
                ->willReturn('tablename');

            $mockOperation
                ->method('isDataFieldSet')
                ->willReturn(true);

            $mockOperation
                ->expects(self::never())
                ->method('setDataFieldForDataHandler');

            $event = new RecordOperationSetupEvent($mockOperation);

            (new InsertTranslationFields())($event);
        }
    }

    #[Test]
    #[DataProvider('provideDataForInsertsCorrectTranslationFields')]
    public function insertsCorrectTranslationFields(
        array $ctrl,
        array $setDataFieldForDataHandlerExpects
    ): void {
        $this->setUpTcaSchema([
            'tablename' => [
                'ctrl' => $ctrl,
                'columns' => array_replace(
                    array_fill_keys($ctrl, ['config' => ['type' => 'passthrough']]),
                    [$ctrl['languageField'] => ['config' => ['type' => 'language']]]
                ),
            ],
        ]);

        $mockLanguage = $this->createMock(SiteLanguage::class);

        $mockLanguage
            ->method('getLanguageId')
            ->willReturn(12);

        $mockMappingRepository = $this->createMock(RemoteIdMappingRepository::class);

        $mockMappingRepository
            ->method('removeAspectsFromRemoteId')
            ->willReturn('baseLanguageRemoteId');

        GeneralUtility::setSingletonInstance(RemoteIdMappingRepository::class, $mockMappingRepository);

        foreach ($this->classNames as $className) {
            $mockOperation = $this->createMock($className);

            $mockOperation
                ->method('getLanguage')
                ->willReturn($mockLanguage);

            $mockOperation
                ->method('getTable')
                ->willReturn('tablename');

            $mockOperation
                ->expects(self::exactly(count($setDataFieldForDataHandlerExpects)))
                ->method('isDataFieldSet')
                ->willReturnOnConsecutiveCalls(
                    ...array_fill(0, count($setDataFieldForDataHandlerExpects), false)
                );

            $invocationCount = self::exactly(count($setDataFieldForDataHandlerExpects));

            $mockOperation
                ->expects($invocationCount)
                ->method('setDataFieldForDataHandler')
                ->willReturnCallback(function ($parameter) use ($invocationCount, $setDataFieldForDataHandlerExpects) {
                    self::assertEquals(
                        $setDataFieldForDataHandlerExpects[$invocationCount->numberOfInvocations() - 1][0],
                        $parameter
                    );

                    return $invocationCount->numberOfInvocations();
                });

            $event = new RecordOperationSetupEvent($mockOperation);

            (new InsertTranslationFields())($event);
        }
    }

    public static function provideDataForInsertsCorrectTranslationFields(): array
    {
        return [
            'without translation source' => [
                [
                    'languageField' => 'languageField1',
                    'transOrigPointerField' => 'transOrigPointerField1',
                ],
                [
                    ['languageField1', 12],
                    ['transOrigPointerField1', 'baseLanguageRemoteId'],
                ],
            ],
            'with translation source' => [
                [
                    'languageField' => 'languageField2',
                    'transOrigPointerField' => 'transOrigPointerField2',
                    'translationSource' => 'translationSource2',
                ],
                [
                    ['languageField2', 12],
                    ['transOrigPointerField2', 'baseLanguageRemoteId'],
                    ['translationSource2', 'baseLanguageRemoteId'],
                ],
            ],
        ];
    }
}
