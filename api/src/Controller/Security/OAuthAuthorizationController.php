<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Controller\Security;

use Jazzfreunde\Api\Service\Security\Attribute\FirewallEntryPoint;
use League\Bundle\OAuth2ServerBundle\Controller\AuthorizationController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Connects OAuth authorization to the existing authentication sessions.
 */
final readonly class OAuthAuthorizationController
{
    public function __construct(
        private AuthorizationController $authorizationController,
        private UrlGeneratorInterface $urls,
    ) {}

    /**
     * Select the authentication session required by the requested scope.
     */
    #[Route('/oauth/authorize', name: 'oauth2_authorize', methods: [Request::METHOD_GET])]
    public function authorize(Request $request): RedirectResponse
    {
        $scope = $request->query->all()['scope'] ?? '';
        $registered = \is_string($scope) && \in_array('registered', explode(' ', trim($scope)), true);
        $route = $registered ? 'oauth2_authorize_registered' : 'oauth2_authorize_guest';
        $query = $request->getQueryString();

        return new RedirectResponse($this->urls->generate($route).(null !== $query ? '?'.$query : ''));
    }

    /**
     * Authorize a verification-code session.
     */
    #[Route('/oauth/authorize/guest', name: 'oauth2_authorize_guest', methods: [Request::METHOD_GET])]
    #[FirewallEntryPoint('low_trust')]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function authorizeGuest(Request $request): Response
    {
        return $this->authorizationController->indexAction($request);
    }

    /**
     * Authorize a login-link session.
     */
    #[Route('/oauth/authorize/registered', name: 'oauth2_authorize_registered', methods: [Request::METHOD_GET])]
    #[FirewallEntryPoint('main')]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function authorizeRegistered(Request $request): Response
    {
        return $this->authorizationController->indexAction($request);
    }
}
