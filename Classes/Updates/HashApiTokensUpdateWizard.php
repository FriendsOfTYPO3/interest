<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\Updates;

use FriendsOfTYPO3\Interest\Domain\Repository\TokenRepository;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Install\Attribute\UpgradeWizard;
use TYPO3\CMS\Install\Updates\ChattyInterface;

/**
 * Replaces API tokens stored in plain text with their hashes. The tokens stay valid.
 */
#[UpgradeWizard('interest_hashApiTokens')]
class HashApiTokensUpdateWizard extends AbstractUpdateWizard implements ChattyInterface
{
    public const IDENTIFIER = 'interest_hashApiTokens';

    public const TITLE = 'Hash API Tokens';

    public const DESCRIPTION = 'Replaces REST API tokens stored in plain text with hashes. The tokens stay valid.';

    protected ?OutputInterface $output = null;

    /**
     * @inheritDoc
     */
    public function setOutput(OutputInterface $output): void
    {
        $this->output = $output;
    }

    /**
     * @inheritDoc
     */
    public function executeUpdate(): bool
    {
        $tokens = $this->getUnhashedTokens();

        foreach ($tokens as $uid => $token) {
            $queryBuilder = $this->getQueryBuilderForTable(TokenRepository::TABLE_NAME);

            $queryBuilder
                ->update(TokenRepository::TABLE_NAME)
                ->set('token', TokenRepository::hashToken($token))
                ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid)))
                ->executeStatement();
        }

        if ($this->output instanceof OutputInterface) {
            $this->output->writeln('Hashed ' . count($tokens) . ' API tokens.');
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function updateNecessary(): bool
    {
        return $this->getUnhashedTokens() !== [];
    }

    /**
     * @inheritDoc
     */
    public function getPrerequisites(): array
    {
        return [];
    }

    /**
     * Returns the tokens stored in plain text.
     *
     * @return array<int, string> Tokens keyed by UID.
     */
    protected function getUnhashedTokens(): array
    {
        $rows = $this->getQueryBuilderForTable(TokenRepository::TABLE_NAME)
            ->select('uid', 'token')
            ->from(TokenRepository::TABLE_NAME)
            ->executeQuery()
            ->fetchAllAssociative();

        $tokens = [];

        foreach ($rows as $row) {
            if ($row['token'] === '' || TokenRepository::isHashedToken((string)$row['token'])) {
                continue;
            }

            $tokens[(int)$row['uid']] = (string)$row['token'];
        }

        return $tokens;
    }
}
