<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Updates;

use FriendsOfTYPO3\Interest\Domain\Repository\TokenRepository;
use FriendsOfTYPO3\Interest\Updates\HashApiTokensUpdateWizard;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\NullOutput;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class HashApiTokensUpdateWizardTest extends FunctionalTestCase
{
    private const PLAIN_TEXT_TOKEN = '0123456789abcdef0123456789abcdef';

    private const HASHED_TOKEN = 'fedcba9876543210fedcba9876543210';

    protected array $testExtensionsToLoad = ['friendsoftypo3/interest'];

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->getConnectionPool()->getConnectionForTable(TokenRepository::TABLE_NAME);

        // Token created before tokens were hashed.
        $connection->insert(
            TokenRepository::TABLE_NAME,
            ['uid' => 1, 'be_user' => 1, 'token' => self::PLAIN_TEXT_TOKEN]
        );

        // Token created after tokens were hashed.
        $connection->insert(
            TokenRepository::TABLE_NAME,
            ['uid' => 2, 'be_user' => 2, 'token' => TokenRepository::hashToken(self::HASHED_TOKEN)]
        );
    }

    #[Test]
    public function plainTextTokensAreHashedAndStayValid(): void
    {
        $tokenRepository = GeneralUtility::makeInstance(TokenRepository::class);

        self::assertSame(
            0,
            $tokenRepository->findBackendUserIdByToken(self::PLAIN_TEXT_TOKEN),
            'Plain text token is not valid before update.'
        );

        $updateWizard = GeneralUtility::makeInstance(HashApiTokensUpdateWizard::class);
        $updateWizard->setOutput(new NullOutput());

        self::assertTrue($updateWizard->updateNecessary(), 'Update is necessary.');
        self::assertTrue($updateWizard->executeUpdate(), 'Update is successful.');
        self::assertFalse($updateWizard->updateNecessary(), 'Update is not necessary after update.');

        self::assertSame(
            [
                1 => TokenRepository::hashToken(self::PLAIN_TEXT_TOKEN),
                2 => TokenRepository::hashToken(self::HASHED_TOKEN),
            ],
            $this->getStoredTokens(),
            'Plain text token is hashed and hashed token is unchanged.'
        );

        self::assertSame(
            1,
            $tokenRepository->findBackendUserIdByToken(self::PLAIN_TEXT_TOKEN),
            'Plain text token is valid after update.'
        );

        self::assertSame(
            2,
            $tokenRepository->findBackendUserIdByToken(self::HASHED_TOKEN),
            'Hashed token is valid after update.'
        );
    }

    #[Test]
    public function updateIsNotNecessaryWithoutPlainTextTokens(): void
    {
        $this
            ->getConnectionPool()
            ->getConnectionForTable(TokenRepository::TABLE_NAME)
            ->delete(TokenRepository::TABLE_NAME, ['uid' => 1]);

        self::assertFalse(
            GeneralUtility::makeInstance(HashApiTokensUpdateWizard::class)->updateNecessary()
        );
    }

    /**
     * @return array<int, string> Stored tokens keyed by UID.
     */
    protected function getStoredTokens(): array
    {
        $rows = $this
            ->getConnectionPool()
            ->getConnectionForTable(TokenRepository::TABLE_NAME)
            ->select(['uid', 'token'], TokenRepository::TABLE_NAME, [], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();

        return array_combine(array_map('intval', array_column($rows, 'uid')), array_column($rows, 'token'));
    }
}
