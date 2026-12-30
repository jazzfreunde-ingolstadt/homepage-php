<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Security\OAuth;

use Jazzfreunde\Api\Entity\Security\User;

/**
 * Distinguishes OAuth account identifiers from guest identities and resolves accounts.
 */
interface OAuthAccountIdentityInterface
{
    /**
     * Returns whether the identifier is a 36-character account UUID, even after scope narrowing.
     */
    public function isAccountIdentifier(string $identifier): bool;

    /**
     * Looks up an account by its OAuth UUID, never by email.
     *
     * @return null|User The account, or null if the identifier is invalid or the account does not exist
     */
    public function findAccount(string $identifier): ?User;
}
