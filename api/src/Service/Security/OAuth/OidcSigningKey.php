<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Security\OAuth;

use Lcobucci\JWT\Encoding\JoseEncoder;
use League\OAuth2\Server\CryptKey;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function is_array;
use function is_string;

/**
 * Exposes the public part of the RSA signing key and computes its JWK thumbprint.
 */
final readonly class OidcSigningKey
{
    /** @param string $publicKey The public PEM or a path understood by League's key loader */
    public function __construct(
        #[Autowire('%env(resolve:OAUTH_PUBLIC_KEY)%')]
        private string $publicKey,
    ) {}

    /**
     * Returns only public key material. The key ID is shared by JWKS and the ID token header.
     *
     * @return array{kty: 'RSA', n: non-empty-string, e: non-empty-string, kid: non-empty-string, alg: 'RS256', use: 'sig'}
     *
     * @throws LogicException If the loaded key has no usable RSA modulus or exponent
     */
    public function jwk(): array
    {
        $pem = (new CryptKey($this->publicKey, keyPermissionsCheck: false))->getKeyContents();
        $publicKey = openssl_pkey_get_public($pem);
        $details = false === $publicKey ? false : openssl_pkey_get_details($publicKey);
        $rsa = $details['rsa'] ?? null;
        if (!is_array($rsa) || !is_string($rsa['e'] ?? null) || !is_string($rsa['n'] ?? null)) {
            throw new LogicException('OIDC requires an RSA public signing key.');
        }

        $encoder = new JoseEncoder();
        $exponent = $encoder->base64UrlEncode($rsa['e']);
        $modulus = $encoder->base64UrlEncode($rsa['n']);
        if ('' === $exponent || '' === $modulus) {
            throw new LogicException('OIDC requires a valid RSA modulus and exponent.');
        }

        $jwk = ['e' => $exponent, 'kty' => 'RSA', 'n' => $modulus];
        $kid = $encoder->base64UrlEncode(hash('sha256', json_encode($jwk, JSON_THROW_ON_ERROR), true));

        return [...$jwk, 'kid' => $kid, 'alg' => 'RS256', 'use' => 'sig'];
    }
}
