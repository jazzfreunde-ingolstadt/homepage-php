<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Controller\Security;

use Jazzfreunde\Api\Service\Security\Attribute\FirewallEntryPoint;
use Jazzfreunde\Api\Service\Security\OAuth\OidcAuthorizationRequestValidator;
use League\Bundle\OAuth2ServerBundle\Controller\AuthorizationController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

use function in_array;
use function is_string;

/**
 * Connects OAuth authorization to the existing authentication sessions.
 */
final readonly class OAuthAuthorizationController
{
    public function __construct(
        private AuthorizationController $authorizationController,
        private UrlGeneratorInterface $urls,
        private Security $security,
        private OidcAuthorizationRequestValidator $oidcRequests,
    ) {}

    /**
     * Select the authentication session required by the requested scope.
     */
    #[Route('/oauth/authorize', name: 'oauth2_authorize', methods: [Request::METHOD_GET])]
    public function authorize(Request $request): RedirectResponse
    {
        $route = $this->requestsScope($request, 'registered') ? 'oauth2_authorize_registered' : 'oauth2_authorize_guest';
        $query = $request->getQueryString();

        return new RedirectResponse($this->urls->generate($route).(null !== $query ? '?'.$query : ''));
    }

    /**
     * Authorize a verification-code session.
     */
    #[Route('/oauth/authorize/guest', name: 'oauth2_authorize_guest', methods: [Request::METHOD_GET])]
    #[FirewallEntryPoint('low_trust')]
    public function authorizeGuest(Request $request): Response
    {
        return $this->authorizeSession($request);
    }

    /**
     * Authorize a login-link session.
     */
    #[Route('/oauth/authorize/registered', name: 'oauth2_authorize_registered', methods: [Request::METHOD_GET])]
    #[FirewallEntryPoint('main')]
    public function authorizeRegistered(Request $request): Response
    {
        return $this->authorizeSession($request);
    }

    /**
     * Checks OIDC errors before requiring an interactive login.
     *
     * @throws AccessDeniedException If the firewall must start the login flow
     */
    private function authorizeSession(Request $request): Response
    {
        $authenticated = $this->security->isGranted('IS_AUTHENTICATED_FULLY');
        if ($this->requestsScope($request, 'openid')) {
            $rejection = $this->oidcRequests->rejectIfInvalid($request, $authenticated);
            if (null !== $rejection) {
                return $rejection;
            }
        }

        if (!$authenticated) {
            throw new AccessDeniedException();
        }

        return $this->authorizationController->indexAction($request);
    }

    /**
     * Checks the raw scope only to select the session or OIDC checks. League validates scopes separately.
     */
    private function requestsScope(Request $request, string $scope): bool
    {
        $requestedScopes = $request->query->all()['scope'] ?? null;

        return is_string($requestedScopes) && in_array($scope, explode(' ', trim($requestedScopes)), true);
    }
}
