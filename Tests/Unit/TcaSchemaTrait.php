<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Unit;

use Symfony\Component\DependencyInjection\Container;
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

/**
 * Makes TCA available through the Schema API in unit tests.
 */
trait TcaSchemaTrait
{
    /**
     * @param array $tca Full TCA, with table names as keys. In TYPO3, all fields named in "ctrl" exist in "columns".
     */
    protected function setUpTcaSchema(array $tca): void
    {
        $schemaFactory = new TcaSchemaFactory(
            new TcaSchemaBuilder(
                new RelationMapBuilder($this->createMock(FlexFormTools::class)),
                new FieldTypeFactory()
            ),
            '',
            $this->createMock(PhpFrontend::class)
        );

        $schemaFactory->rebuild($tca);

        $container = new Container();

        $container->set(TcaSchemaFactory::class, $schemaFactory);

        // Used by BackendUtility::getTCAtypeValue() in TYPO3 v14.3.13 and later.
        if (class_exists(RecordTypeResolver::class)) {
            $container->set(
                RecordTypeResolver::class,
                new RecordTypeResolver($schemaFactory, $this->createMock(ConnectionPool::class), new Context())
            );
        }

        GeneralUtility::setContainer($container);
    }

    protected function tearDown(): void
    {
        GeneralUtility::setContainer(new Container());

        parent::tearDown();
    }
}
