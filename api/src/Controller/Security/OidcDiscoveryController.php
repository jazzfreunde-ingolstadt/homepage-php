<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Controller\Security;

use Jazzfreunde\Api\Service\Security\OAuth\Model\OidcDiscoveryResponse;
use Jazzfreunde\Api\Service\Security\OAuth\OidcSigningKey;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Publishes discovery metadata and the public key for verifying ID tokens.
 */
final readonly class OidcDiscoveryController
{
    /** @param string $issuer The configured public URL, independent of the request host */
    public function __construct(
        private OidcSigningKey $key,
        #[Autowire('%env(APP_URL)%')]
        private string $issuer,
    ) {}

    /**
     * Returns the provider metadata clients use to configure the authorization code flow.
     */
    #[Route('/.well-known/openid-configuration', name: 'oidc_discovery', methods: [Request::METHOD_GET])]
    public function discovery(): OidcDiscoveryResponse
    {
        return new OidcDiscoveryResponse($this->issuer);
    }

    /**
     * Returns the active public key as a JSON Web Key Set.
     */
    #[Route('/oauth/jwks', name: 'oidc_jwks', methods: [Request::METHOD_GET])]
    public function jwks(): JsonResponse
    {
        return new JsonResponse(['keys' => [$this->key->jwk()]]);
    }
}
