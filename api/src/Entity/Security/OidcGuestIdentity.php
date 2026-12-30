<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Entity\Security;

use Doctrine\ORM\Mapping as ORM;

/**
 * Maps a normalized, verified email to a stable guest subject independent of any registered account.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oidc_guest_identities')]
class OidcGuestIdentity
{
    /**
     * @param string $subject The guest UUID used as the OIDC subject
     * @param string $email   The normalized email verified by the guest login
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 36)]
        public readonly string $subject,
        #[ORM\Column(length: 254, unique: true)]
        public readonly string $email,
    ) {}
}
