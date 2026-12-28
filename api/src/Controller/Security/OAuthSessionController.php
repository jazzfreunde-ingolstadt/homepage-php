<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Controller\Security;

use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authenticator\AccessTokenAuthenticator;

/**
 * Exposes the current OAuth token's authenticated identity.
 */
final readonly class OAuthSessionController
{
    public function __construct(private Security $security) {}

    /**
     * Return the token subject and granted scopes.
     */
    #[Route('/api/me', name: 'oauth_session', methods: [Request::METHOD_GET])]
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
