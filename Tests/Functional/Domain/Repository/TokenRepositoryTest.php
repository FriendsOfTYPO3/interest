<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Tests\Functional\Domain\Repository;

use FriendsOfTYPO3\Interest\Domain\Repository\TokenRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class TokenRepositoryTest extends FunctionalTestCase
{
    /**
     * @var array<non-empty-string>
     */
    protected array $testExtensionsToLoad = ['typo3conf/ext/interest'];

    /**
     * @var TokenRepository
     */
    protected $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new TokenRepository();
    }

    protected function tearDown(): void
    {
        putenv('APP_INTEREST_TOKEN_TTL');

        parent::tearDown();
    }

    #[Test]
    public function createTokenReturnsHashWithExpiryGreaterThanCreationDate(): void
    {
        $token = $this->subject->createTokenForBackendUser(1);

        self::assertIsString($token, 'Token is a string.');
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token, 'Token is a 32-character hexademical string.');

        $databaseRow = $this
            ->getConnectionPool()
            ->getConnectionForTable(TokenRepository::TABLE_NAME)
            ->executeQuery('SELECT * FROM ' . TokenRepository::TABLE_NAME)
            ->fetchAssociative();

        self::assertNotEquals(
            $databaseRow['crdate'],
            $databaseRow['expiry'],
            'Expiry is not creation date.'
        );

        self::assertNotEquals(
            0,
            $databaseRow['expiry'],
            'Expiry is not zero.'
        );

        self::assertGreaterThan(
            $databaseRow['crdate'],
            $databaseRow['expiry'],
            'Expiry is greater than creation date.'
        );

        $returnedUserId = $this->subject->findBackendUserIdByToken($token);

        self::assertIsInt(
            $returnedUserId,
            'Returned user ID is integer.'
        );

        self::assertEquals(
            1,
            $returnedUserId,
            'Correct user ID is returned for token.'
        );
    }

    #[Test]
    public function tokenIsStoredAsHash(): void
    {
        $token = $this->subject->createTokenForBackendUser(1);

        $storedToken = $this->getTokenRow()['token'];

        self::assertNotSame($token, $storedToken, 'Token is not stored in plain text.');
        self::assertSame(hash('sha256', $token), $storedToken, 'Token is stored as SHA-256 hash.');
    }

    #[Test]
    public function tokenWithLifetimeZeroDoesNotExpire(): void
    {
        putenv('APP_INTEREST_TOKEN_TTL=0');

        $token = $this->subject->createTokenForBackendUser(1);

        self::assertSame(0, (int)$this->getTokenRow()['expiry'], 'Expiry is zero.');
        self::assertSame(1, $this->subject->findBackendUserIdByToken($token), 'Token is valid.');
    }

    #[Test]
    public function tokenExpiresAfterLifetime(): void
    {
        putenv('APP_INTEREST_TOKEN_TTL=3600');

        $timeBeforeCreation = time();

        $token = $this->subject->createTokenForBackendUser(1);

        $expiry = (int)$this->getTokenRow()['expiry'];

        self::assertGreaterThanOrEqual($timeBeforeCreation + 3600, $expiry, 'Expiry is after lifetime.');
        self::assertLessThanOrEqual(time() + 3600, $expiry, 'Expiry is not later than lifetime.');
        self::assertSame(1, $this->subject->findBackendUserIdByToken($token), 'Token is valid.');
    }

    #[Test]
    public function expiredTokenIsNotFound(): void
    {
        $token = $this->subject->createTokenForBackendUser(1);

        $this
            ->getConnectionPool()
            ->getConnectionForTable(TokenRepository::TABLE_NAME)
            ->update(TokenRepository::TABLE_NAME, ['expiry' => time() - 1], ['be_user' => 1]);

        self::assertSame(0, $this->subject->findBackendUserIdByToken($token), 'Expired token is not valid.');
    }

    #[Test]
    public function expiredTokensAreDeletedWhenTokenIsCreated(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(TokenRepository::TABLE_NAME);

        $connection->insert(TokenRepository::TABLE_NAME, ['uid' => 1, 'be_user' => 1, 'expiry' => time() - 1]);
        $connection->insert(TokenRepository::TABLE_NAME, ['uid' => 2, 'be_user' => 1, 'expiry' => time() + 3600]);
        $connection->insert(TokenRepository::TABLE_NAME, ['uid' => 3, 'be_user' => 1, 'expiry' => 0]);

        $this->subject->createTokenForBackendUser(1);

        $remainingUids = array_map(
            'intval',
            $connection
                ->select(['uid'], TokenRepository::TABLE_NAME, [], [], ['uid' => 'ASC'])
                ->fetchFirstColumn()
        );

        self::assertSame([2, 3, 4], $remainingUids, 'Only the expired token is deleted.');
    }

    #[Test]
    public function deleteExpiredTokensReturnsNumberOfDeletedTokens(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(TokenRepository::TABLE_NAME);

        $connection->insert(TokenRepository::TABLE_NAME, ['be_user' => 1, 'expiry' => time() - 3600]);
        $connection->insert(TokenRepository::TABLE_NAME, ['be_user' => 2, 'expiry' => time() - 1]);
        $connection->insert(TokenRepository::TABLE_NAME, ['be_user' => 1, 'expiry' => 0]);

        self::assertSame(2, $this->subject->deleteExpiredTokens());
    }

    /**
     * Returns the only row in the token table.
     *
     * @return array<string, mixed>
     */
    protected function getTokenRow(): array
    {
        $rows = $this
            ->getConnectionPool()
            ->getConnectionForTable(TokenRepository::TABLE_NAME)
            ->select(['*'], TokenRepository::TABLE_NAME)
            ->fetchAllAssociative();

        self::assertCount(1, $rows, 'One token is stored.');

        return $rows[0];
    }
}
