<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Security\OAuth;

use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Override;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Validates OAuth tokens and loads users according to the token's authentication level.
 */
final readonly class AccessTokenHandler implements AccessTokenHandlerInterface
{
    /**
     * @param UserProviderInterface<UserInterface> $registeredUsers
     * @param UserProviderInterface<UserInterface> $temporaryUsers
     */
    public function __construct(
        private ResourceServer $resourceServer,
        private ServerRequestFactoryInterface $requests,
        private UserProviderInterface $registeredUsers,
        private UserProviderInterface $temporaryUsers,
    ) {}

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getUserBadgeFrom(string $accessToken): UserBadge
    {
        $request = $this->requests->createServerRequest('GET', '/')
            ->withHeader('Authorization', 'Bearer '.$accessToken);

        try {
            $request = $this->resourceServer->validateAuthenticatedRequest($request);
        } catch (OAuthServerException $exception) {
            throw new BadCredentialsException('Invalid access token.', 0, $exception);
        }

        $identifier = $request->getAttribute('oauth_user_id');
        $scopes = $request->getAttribute('oauth_scopes');
        if (!\is_string($identifier) || '' === $identifier || !\is_array($scopes)) {
            throw new BadCredentialsException('Invalid access token.');
        }

        $provider = \in_array('registered', $scopes, true) ? $this->registeredUsers : $this->temporaryUsers;

        return new UserBadge($identifier, $provider->loadUserByIdentifier(...), ['scope' => $scopes]);
    }
}
