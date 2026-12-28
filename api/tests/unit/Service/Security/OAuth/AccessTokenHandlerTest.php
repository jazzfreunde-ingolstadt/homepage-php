<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Service\Security\OAuth;

use Jazzfreunde\Api\Service\Security\OAuth\AccessTokenHandler;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * @internal
 *
 * @coversNothing
 */
final class AccessTokenHandlerTest extends TestCase
{
    private const string EMAIL = 'member@example.test';

    /** @param list<string> $scopes */
    #[TestWith([['authenticated'], false])]
    #[TestWith([['authenticated', 'registered'], true])]
    public function testLoadsIdentityFromProviderAllowedByVerifiedScopes(array $scopes, bool $registered): void
    {
        $resourceServer = $this->createMock(ResourceServer::class);
        $resourceServer->expects(self::once())
            ->method('validateAuthenticatedRequest')
            ->willReturnCallback(static function (ServerRequestInterface $request) use ($scopes): ServerRequestInterface {
                self::assertSame('Bearer test-token', $request->getHeaderLine('Authorization'));

                return $request->withAttribute('oauth_user_id', self::EMAIL)->withAttribute('oauth_scopes', $scopes);
            });
        $user = $this->createStub(UserInterface::class);
        $allowedProvider = $this->createMock(UserProviderInterface::class);
        $allowedProvider->expects(self::once())->method('loadUserByIdentifier')->with(self::EMAIL)->willReturn($user);
        $otherProvider = $this->createMock(UserProviderInterface::class);
        $otherProvider->expects(self::never())->method('loadUserByIdentifier');

        $handler = new AccessTokenHandler(
            $resourceServer,
            new Psr17Factory(),
            $registered ? $allowedProvider : $otherProvider,
            $registered ? $otherProvider : $allowedProvider,
        );
        $badge = $handler->getUserBadgeFrom('test-token');

        self::assertSame($user, $badge->getUser());
        self::assertSame(self::EMAIL, $badge->getUserIdentifier());
        self::assertSame(['scope' => $scopes], $badge->getAttributes());
    }

    public function testTranslatesLeagueRejectionToAuthenticationFailure(): void
    {
        $resourceServer = $this->createStub(ResourceServer::class);
        $rejection = OAuthServerException::accessDenied();
        $resourceServer->method('validateAuthenticatedRequest')->willThrowException($rejection);
        $provider = $this->createStub(UserProviderInterface::class);
        $handler = new AccessTokenHandler($resourceServer, new Psr17Factory(), $provider, $provider);

        try {
            $handler->getUserBadgeFrom('invalid');
            self::fail('A rejected token must not produce a user badge.');
        } catch (BadCredentialsException $exception) {
            self::assertSame($rejection, $exception->getPrevious());
        }
    }

    #[TestWith([null, ['registered']], 'missing subject')]
    #[TestWith(['', ['registered']], 'empty subject')]
    #[TestWith([self::EMAIL, 'registered'], 'non-array scopes')]
    public function testRejectsIncompleteValidatedClaims(?string $subject, mixed $scopes): void
    {
        $factory = new Psr17Factory();
        $resourceServer = $this->createStub(ResourceServer::class);
        $resourceServer->method('validateAuthenticatedRequest')->willReturn(
            $factory->createServerRequest('GET', '/')->withAttribute('oauth_user_id', $subject)->withAttribute('oauth_scopes', $scopes),
        );
        $provider = $this->createStub(UserProviderInterface::class);
        $handler = new AccessTokenHandler($resourceServer, $factory, $provider, $provider);

        $this->expectException(BadCredentialsException::class);
        $handler->getUserBadgeFrom('test-token');
    }
}
