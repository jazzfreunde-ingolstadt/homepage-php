<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Security\OAuth\Model;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Publishes the first-party provider's supported OpenID Connect capabilities.
 */
#[Exclude]
final class OidcDiscoveryResponse extends JsonResponse
{
    /** @param string $issuer The configured public URL, also used as the base for endpoint URLs */
    public function __construct(string $issuer)
    {
        $origin = rtrim($issuer, '/');

        parent::__construct([
            'issuer' => $issuer,
            'authorization_endpoint' => $origin.'/oauth/authorize',
            'token_endpoint' => $origin.'/oauth/token',
            'jwks_uri' => $origin.'/oauth/jwks',
            'scopes_supported' => ['openid', 'email', 'authenticated', 'registered'],
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'code_challenge_methods_supported' => ['S256'],
            'request_uri_parameter_supported' => false,
            'claims_supported' => ['iss', 'sub', 'aud', 'iat', 'exp', 'nonce', 'email', 'email_verified', 'roles'],
        ]);
    }
}
