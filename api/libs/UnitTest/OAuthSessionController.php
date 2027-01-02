<?php

declare(strict_types=1);

namespace Jazzfreunde\UnitTest;

use Jazzfreunde\Api\Service\Security\Attribute\FirewallEntryPoint;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authenticator\AccessTokenAuthenticator;

/**
 * Test-only bearer resource for exercising the authenticator over HTTP.
 */
#[FirewallEntryPoint('oauth_api')]
final readonly class OAuthSessionController
{
    public function __construct(private Security $security) {}

    /**
     * Returns the access token's user identifier and scopes for assertions, not the OIDC subject.
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function __invoke(): JsonResponse
    {
        $token = $this->security->getToken();
        $user = $this->security->getUser();
        if (null === $token || null === $user) {
            throw new LogicException('OAuth authentication is required.');
        }

        return new JsonResponse(
            [
                'subject' => $user->getUserIdentifier(),
                'scopes' => $token->getAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE),
            ],
            headers: ['Cache-Control' => 'no-store'],
        );
    }
}
