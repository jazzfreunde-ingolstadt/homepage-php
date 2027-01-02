<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Service\Security\OAuth;

use Doctrine\ORM\EntityManagerInterface;
use Jazzfreunde\Api\Entity\Security\User;
use Jazzfreunde\Api\Service\Security\OAuth\AccessTokenHandler;
use Jazzfreunde\Api\Service\Security\OAuth\OAuthAccountIdentity;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 *
 * @coversNothing
 */
final class AccessTokenHandlerTest extends TestCase
{
    private const string EMAIL = 'member@example.test';
    private const string ACCOUNT_UUID = 'e05aa696-0b29-4beb-9fac-a3218c45acf6';

    /** @param list<string> $scopes */
    #[TestWith([self::EMAIL, ['authenticated'], false])]
    #[TestWith([self::ACCOUNT_UUID, ['authenticated', 'registered'], true])]
    public function testLoadsIdentityFromProviderAllowedByVerifiedScopes(string $identifier, array $scopes, bool $registered): void
    {
        $resourceServer = $this->createMock(ResourceServer::class);
        $resourceServer->expects(self::once())
            ->method('validateAuthenticatedRequest')
            ->willReturnCallback(static function (ServerRequestInterface $request) use ($identifier, $scopes): ServerRequestInterface {
                self::assertSame('Bearer test-token', $request->getHeaderLine('Authorization'));

                return $request->withAttribute('oauth_user_id', $identifier)->withAttribute('oauth_scopes', $scopes);
            });
        $entities = $this->createMock(EntityManagerInterface::class);
        $temporaryUsers = $this->createMock(UserProviderInterface::class);
        if ($registered) {
            $user = $this->createStub(User::class);
            $user->uuid = Uuid::fromRfc4122(self::ACCOUNT_UUID);
            $entities->expects(self::once())->method('find')->with(User::class, $user->uuid)->willReturn($user);
            $temporaryUsers->expects(self::never())->method('loadUserByIdentifier');
        } else {
            $user = $this->createStub(UserInterface::class);
            $entities->expects(self::never())->method('find');
            $temporaryUsers->expects(self::once())->method('loadUserByIdentifier')->with(self::EMAIL)->willReturn($user);
        }

        $handler = new AccessTokenHandler($resourceServer, new Psr17Factory(), new OAuthAccountIdentity($entities), $temporaryUsers);
        $badge = $handler->getUserBadgeFrom('test-token');

        self::assertSame($user, $badge->getUser());
        self::assertSame($identifier, $badge->getUserIdentifier());
        self::assertSame(['scope' => $scopes], $badge->getAttributes());
    }

    public function testTranslatesLeagueRejectionToAuthenticationFailure(): void
    {
        $resourceServer = $this->createStub(ResourceServer::class);
        $rejection = OAuthServerException::accessDenied();
        $resourceServer->method('validateAuthenticatedRequest')->willThrowException($rejection);
        $provider = $this->createStub(UserProviderInterface::class);
        $handler = new AccessTokenHandler($resourceServer, new Psr17Factory(), new OAuthAccountIdentity($this->createStub(EntityManagerInterface::class)), $provider);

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
    #[TestWith([self::EMAIL, ['registered']], 'an email cannot identify a registered account')]
    #[TestWith([self::ACCOUNT_UUID, ['authenticated']], 'missing account cannot become a guest identity')]
    public function testRejectsIncompleteValidatedClaims(?string $subject, mixed $scopes): void
    {
        $factory = new Psr17Factory();
        $resourceServer = $this->createStub(ResourceServer::class);
        $resourceServer->method('validateAuthenticatedRequest')->willReturn(
            $factory->createServerRequest('GET', '/')->withAttribute('oauth_user_id', $subject)->withAttribute('oauth_scopes', $scopes),
        );
        $provider = $this->createStub(UserProviderInterface::class);
        $handler = new AccessTokenHandler($resourceServer, $factory, new OAuthAccountIdentity($this->createStub(EntityManagerInterface::class)), $provider);

        $this->expectException(BadCredentialsException::class);
        $handler->getUserBadgeFrom('test-token');
    }
}
