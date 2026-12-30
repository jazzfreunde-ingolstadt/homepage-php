<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Entity\Security;

use Doctrine\ORM\Mapping as ORM;
use League\Bundle\OAuth2ServerBundle\Model\AuthorizationCode;

/**
 * Stores the identity claims captured for an authorization code until League deletes the code.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oidc_authorizations')]
class OidcAuthorization
{
    /**
     * @param AuthorizationCode $code            The League code to which this context belongs
     * @param string            $subject         The guest or registered account UUID
     * @param null|string       $nonce           The client nonce, or null if it was omitted
     * @param list<string>      $roles           The roles at authorization time, empty for guests
     * @param null|string       $registeredEmail The verified account email when requested by scope
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: AuthorizationCode::class)]
        #[ORM\JoinColumn(name: 'code_id', referencedColumnName: 'identifier', nullable: false, onDelete: 'CASCADE')]
        private readonly AuthorizationCode $code,
        #[ORM\Column(length: 36)]
        public readonly string $subject,
        #[ORM\Column(type: 'text', nullable: true)]
        public readonly ?string $nonce,
        #[ORM\Column]
        public readonly array $roles,
        #[ORM\Column(length: 254, nullable: true)]
        public readonly ?string $registeredEmail,
    ) {}
}
