<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Security\OAuth;

use DateTimeImmutable;
use Jazzfreunde\Api\Entity\Security\OidcAuthorization;
use Lcobucci\JWT\Encoding\ChainedFormatter;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Builder;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use LogicException;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

use function in_array;

/**
 * Adds a signed ID token to League's bearer response for an OpenID Connect code exchange.
 */
final class OidcTokenResponse extends BearerTokenResponse
{
    public function __construct(
        private readonly RequestStack $requests,
        private readonly OidcSigningKey $key,
        #[Autowire('%env(APP_URL)%')]
        private readonly string $issuer,
    ) {}

    /**
     * Signs the redeemed code's identity snapshot. Plain OAuth and refresh responses get no ID token.
     *
     * @return array{id_token?: non-empty-string}
     *
     * @throws LogicException If a required request, identity claim or signing configuration is missing
     */
    #[Override]
    protected function getExtraParams(AccessTokenEntityInterface $accessToken): array
    {
        $scopes = array_map(static fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(), $accessToken->getScopes());
        if (!in_array('openid', $scopes, true)) {
            return [];
        }

        $request = $this->requests->getCurrentRequest() ?? throw new LogicException('OIDC token generation requires an HTTP request.');
        if ('refresh_token' === ($request->request->all()['grant_type'] ?? null)) {
            return [];
        }

        $authorization = $request->attributes->get(OidcAuthorization::class);
        if (!$authorization instanceof OidcAuthorization) {
            throw new LogicException('The redeemed OIDC authorization code has no identity context.');
        }
        $contents = $this->privateKey->getKeyContents();
        if ('' === $this->issuer || '' === $authorization->subject || '' === $contents) {
            throw new LogicException('OIDC ID tokens require an issuer, subject and private signing key.');
        }
        $issuedAt = new DateTimeImmutable();
        $builder = (new Builder(new JoseEncoder(), ChainedFormatter::withUnixTimestampDates()))
            ->withHeader('kid', $this->key->jwk()['kid'])
            ->issuedBy($this->issuer)
            ->permittedFor($accessToken->getClient()->getIdentifier())
            ->relatedTo($authorization->subject)
            ->identifiedBy(Uuid::v4()->toRfc4122())
            ->issuedAt($issuedAt)
            ->expiresAt($issuedAt->modify('+5 minutes'))
            ->withClaim('roles', $authorization->roles);
        if (null !== $authorization->nonce) {
            $builder = $builder->withClaim('nonce', $authorization->nonce);
        }
        if (in_array('email', $scopes, true)) {
            $email = in_array('registered', $scopes, true)
                ? $authorization->registeredEmail ?? throw new LogicException('The OIDC authorization has no verified account email.')
                : $accessToken->getUserIdentifier();
            $builder = $builder
                ->withClaim('email', $email)
                ->withClaim('email_verified', true);
        }

        $key = InMemory::plainText($contents, $this->privateKey->getPassPhrase() ?? '');

        return ['id_token' => $builder->getToken(new Sha256(), $key)->toString()];
    }
}
