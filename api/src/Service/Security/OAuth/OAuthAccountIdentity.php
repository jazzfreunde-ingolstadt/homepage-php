<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Security\OAuth;

use Doctrine\ORM\EntityManagerInterface;
use Jazzfreunde\Api\Entity\Security\User;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Uid\Uuid;

/**
 * Keeps OAuth account identifiers separate from email-based login and guest identities.
 */
#[AsAlias]
final readonly class OAuthAccountIdentity implements OAuthAccountIdentityInterface
{
    public function __construct(private EntityManagerInterface $entities) {}

    /** {@inheritDoc} */
    #[Override]
    public function isAccountIdentifier(string $identifier): bool
    {
        return Uuid::isValid($identifier, Uuid::FORMAT_RFC_9562);
    }

    /** {@inheritDoc} */
    #[Override]
    public function findAccount(string $identifier): ?User
    {
        return $this->isAccountIdentifier($identifier)
            ? $this->entities->find(User::class, Uuid::fromRfc4122($identifier))
            : null;
    }
}
