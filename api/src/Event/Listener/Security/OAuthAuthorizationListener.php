<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Event\Listener\Security;

use Jazzfreunde\Api\Entity\Security\User;
use Jazzfreunde\Api\Service\Security\OAuth\OAuthAccountIdentityInterface;
use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\Event\ScopeResolveEvent;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use League\OAuth2\Server\Exception\OAuthServerException;
use LogicException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function in_array;
use function is_string;

/**
 * Approves the first-party client and requires a login-link session for registered access.
 */
#[AsEventListener(event: OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE, method: '__invoke')]
#[AsEventListener(event: OAuth2Events::SCOPE_RESOLVE, method: 'validateAccountGrant')]
final readonly class OAuthAuthorizationListener
{
    private const string FIRST_PARTY_CLIENT_ID = 'webapp';

    public function __construct(
        private RequestStack $requests,
        private OAuthAccountIdentityInterface $accounts,
    ) {}

    /**
     * Approves only the webapp with S256 PKCE and checks that registered scope uses the registered route.
     */
    public function __invoke(AuthorizationRequestResolveEvent $event): void
    {
        $scopes = array_map(strval(...), $event->getScopes());
        if (self::FIRST_PARTY_CLIENT_ID !== $event->getClient()->getIdentifier()
            || $event->getClient()->isConfidential()
            || 'S256' !== $event->getCodeChallengeMethod()
            || [] === $scopes
        ) {
            $event->resolveAuthorization(false);

            return;
        }

        $request = $this->requests->getCurrentRequest();
        if (null === $request) {
            throw new LogicException('An authorization request is required.');
        }

        if (in_array('registered', $scopes, true)) {
            $user = $event->getUser();
            if ('oauth2_authorize_registered' !== $request->attributes->get('_route')
                || !$user instanceof User
                || null === ($user->uuid ?? null)
            ) {
                $event->resolveAuthorization(false);

                return;
            }

            $event->setUser(new InMemoryUser($user->uuid->toRfc4122(), null));
        }

        $event->resolveAuthorization(true);
    }

    /**
     * Rejects issuance from an account-bound code or refresh token if its account no longer exists.
     *
     * @throws OAuthServerException If the grant does not identify an existing registered account
     */
    public function validateAccountGrant(ScopeResolveEvent $event): void
    {
        $identifier = $event->getUserIdentifier();
        $registered = in_array('registered', array_map(strval(...), $event->getScopes()), true);
        if (!$registered && (!is_string($identifier) || !$this->accounts->isAccountIdentifier($identifier))) {
            return;
        }

        if (!is_string($identifier) || null === $this->accounts->findAccount($identifier)) {
            throw OAuthServerException::invalidGrant('The grant does not identify an active account.');
        }
    }
}
