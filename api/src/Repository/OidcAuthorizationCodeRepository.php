<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Jazzfreunde\Api\Entity\Security\OidcAuthorization;
use Jazzfreunde\Api\Entity\Security\User;
use League\Bundle\OAuth2ServerBundle\Model\AuthorizationCode;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use LogicException;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

use function in_array;

/**
 * Adds OIDC identity context to League's authorization codes without changing plain OAuth grants.
 */
#[AsDecorator('league.oauth2_server.repository.auth_code')]
final readonly class OidcAuthorizationCodeRepository implements AuthCodeRepositoryInterface
{
    /**
     * @param AuthCodeRepositoryInterface $inner League's original authorization-code repository
     */
    public function __construct(
        #[AutowireDecorated]
        private AuthCodeRepositoryInterface $inner,
        private EntityManagerInterface $entities,
        private OidcGuestIdentityRepository $guests,
        private Security $security,
        private RequestStack $requests,
    ) {}

    /** {@inheritDoc} */
    #[Override]
    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return $this->inner->getNewAuthCode();
    }

    /**
     * Persists the code and its OIDC context in one transaction.
     *
     * Uses registered account roles only when the authorized scopes include registered.
     */
    #[Override]
    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $scopes = array_map(static fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(), $authCodeEntity->getScopes());
        if (!in_array('openid', $scopes, true)) {
            $this->inner->persistNewAuthCode($authCodeEntity);

            return;
        }

        $request = $this->currentRequest();
        $nonce = $request->query->has('nonce') ? $request->query->getString('nonce') : null;

        $user = $this->security->getUser();
        $registeredEmail = null;
        $roles = [];
        if (in_array('registered', $scopes, true)) {
            if (!$user instanceof User || null === ($user->uuid ?? null)) {
                throw new LogicException('Registered OIDC authorization requires a persisted account.');
            }
            $subject = $user->uuid->toRfc4122();
            if ($subject !== $authCodeEntity->getUserIdentifier()) {
                throw new LogicException('OIDC authorization requires a matching authenticated account.');
            }
            $roles = array_values($user->getRoles());
            if (in_array('email', $scopes, true)) {
                $registeredEmail = $user->getUserIdentifier();
            }
        } else {
            if (null === $user || $user->getUserIdentifier() !== $authCodeEntity->getUserIdentifier()) {
                throw new LogicException('OIDC authorization requires a matching authenticated user.');
            }
            $email = $user->getUserIdentifier();
            $subject = $this->guests->findSubjectForEmail($email) ?? $this->guests->createSubjectForEmail($email);
        }

        $this->entities->wrapInTransaction(function () use ($authCodeEntity, $subject, $nonce, $roles, $registeredEmail): void {
            $this->inner->persistNewAuthCode($authCodeEntity);
            $code = $this->entities->getReference(AuthorizationCode::class, $authCodeEntity->getIdentifier())
                ?? throw new LogicException('League did not persist the OIDC authorization code.');
            $this->entities->persist(new OidcAuthorization($code, $subject, $nonce, $roles, $registeredEmail));
        });
    }

    /**
     * Passes the redeemed code's context to token serialization through the current request.
     *
     * League calls this after validating the code, its client and its PKCE verifier.
     */
    #[Override]
    public function revokeAuthCode(string $codeId): void
    {
        $this->inner->revokeAuthCode($codeId);
        $authorization = $this->entities->find(OidcAuthorization::class, $codeId);
        if (null !== $authorization) {
            $this->currentRequest()->attributes->set(OidcAuthorization::class, $authorization);
        }
    }

    /** {@inheritDoc} */
    #[Override]
    public function isAuthCodeRevoked(string $codeId): bool
    {
        return $this->inner->isAuthCodeRevoked($codeId);
    }

    /**
     * @throws LogicException If no authorization or token exchange HTTP request is active
     */
    private function currentRequest(): Request
    {
        return $this->requests->getCurrentRequest() ?? throw new LogicException('OIDC authorization requires an HTTP request.');
    }
}
