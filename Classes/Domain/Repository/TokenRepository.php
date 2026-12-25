<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Domain\Repository;

use Doctrine\DBAL\Result;
use FriendsOfTYPO3\Interest\Domain\Repository\Exception\InvalidQueryResultException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Crypto\Random;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Repository for bearer tokens.
 */
class TokenRepository extends AbstractRepository
{
    public const TABLE_NAME = 'tx_interest_api_token';

    /**
     * Returns the UID for the backend user matching the token (or zero if no user was found or the token has expired).
     *
     * @param string $token
     * @return int
     * @throws InvalidQueryResultException
     */
    public function findBackendUserIdByToken(string $token): int
    {
        $queryBuilder = $this->getQueryBuilder();

        $result = $queryBuilder
            ->select('be_user')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('token', $queryBuilder->createNamedParameter(self::hashToken($token))),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('expiry', 0),
                    $queryBuilder->expr()->gt('expiry', time())
                )
            )
            ->executeQuery();

        if (!($result instanceof Result)) {
            throw new InvalidQueryResultException(
                'Query result was not an instance of ' . Result::class,
                1648879886671
            );
        }

        return (int)$result->fetchOne();
    }

    /**
     * @param int $id The backend user ID.
     * @return string
     */
    public function createTokenForBackendUser(int $id): string
    {
        $this->deleteExpiredTokens();

        $token = GeneralUtility::makeInstance(Random::class)
            ->generateRandomHexString(32);

        $tokenLifetime
            = getenv('APP_INTEREST_TOKEN_TTL') !== false
            ? (int)getenv('APP_INTEREST_TOKEN_TTL')
            : (int)GeneralUtility::makeInstance(ExtensionConfiguration::class)
                ->get('interest', 'tokenLifetime');

        $queryBuilder = $this->getQueryBuilder();

        $queryBuilder
            ->insert(self::TABLE_NAME)
            ->values([
                'pid' => 0,
                'tstamp' => time(),
                'crdate' => time(),
                'token' => self::hashToken($token),
                'be_user' => $id,
                // Zero means no expiry.
                'expiry' => $tokenLifetime === 0 ? 0 : time() + $tokenLifetime,
            ])
            ->executeStatement();

        return $token;
    }

    /**
     * Deletes expired tokens. Tokens with zero expiry never expire.
     *
     * @return int The number of deleted tokens.
     */
    public function deleteExpiredTokens(): int
    {
        $queryBuilder = $this->getQueryBuilder();

        return $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->gt('expiry', 0),
                $queryBuilder->expr()->lte('expiry', time())
            )
            ->executeStatement();
    }

    /**
     * Returns the hash of a token. Only the hash is stored in the database, so the tokens can't be read from it.
     *
     * @param string $token
     * @return string
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Returns true if the stored token value is a hash, as created by hashToken(). Tokens created before the tokens
     * were hashed are stored as 32-character strings.
     *
     * @param string $storedToken
     * @return bool
     */
    public static function isHashedToken(string $storedToken): bool
    {
        return preg_match('/^[0-9a-f]{64}$/', $storedToken) === 1;
    }
}
