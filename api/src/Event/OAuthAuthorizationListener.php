<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Event;

use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Approves the first-party client and requires a login-link session for registered access.
 */
#[AsEventListener(event: OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE)]
final readonly class OAuthAuthorizationListener
{
    public function __construct(
        private RequestStack $requests,
        #[Autowire('%env(OAUTH_FIRST_PARTY_CLIENT_ID)%')]
        private string $firstPartyClientId,
    ) {}

    /**
     * Resolve a validated authorization request.
     */
    public function __invoke(AuthorizationRequestResolveEvent $event): void
    {
        $scopes = array_map(strval(...), $event->getScopes());
        if ($event->getClient()->getIdentifier() !== $this->firstPartyClientId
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

        if (\in_array('registered', $scopes, true) && 'oauth2_authorize_registered' !== $request->attributes->get('_route')) {
            $event->resolveAuthorization(false);

            return;
        }

        $event->resolveAuthorization(true);
    }
}
