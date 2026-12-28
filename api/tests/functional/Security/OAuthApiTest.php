<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Security;

use Doctrine\ORM\EntityManagerInterface;
use Jazzfreunde\Api\Service\Security\UserProvider\TemporaryUserProvider;
use Jazzfreunde\UnitTest\OAuthWebTestCase;
use League\Bundle\OAuth2ServerBundle\Model\AccessToken;
use League\Bundle\OAuth2ServerBundle\Model\AuthorizationCode;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Request;

/**
 * @internal
 *
 * @coversNothing
 */
final class OAuthApiTest extends OAuthWebTestCase
{
    #[TestWith(['authenticated', '/oauth/authorize/guest'])]
    #[TestWith(['authenticated registered', '/oauth/authorize/registered'])]
    #[TestWith([null, '/oauth/authorize/guest'])]
    public function testAuthorizationRoutesByScopeAndPreservesQuery(?string $scope, string $expectedPath): void
    {
        $parameters = $this->authorizationParameters($scope ?? '');
        if (null === $scope) {
            unset($parameters['scope']);
        }

        $this->client->request(Request::METHOD_GET, '/oauth/authorize', $parameters);

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertSame($expectedPath, parse_url($location, PHP_URL_PATH));
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        self::assertEquals($parameters, $query);
    }

    #[TestWith(['registered'])]
    #[TestWith([''])]
    public function testGuestEndpointDeniesUnapprovedScopes(string $scope): void
    {
        $this->startGuestSession();

        $this->client->request(Request::METHOD_GET, '/oauth/authorize/guest', $this->authorizationParameters($scope));

        self::assertResponseRedirects();
        self::assertStringContainsString('error=access_denied', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAuthorizationRejectsUnregisteredCallback(): void
    {
        $this->startGuestSession();
        $parameters = $this->authorizationParameters('authenticated');
        $parameters['redirect_uri'] = 'https://other.example.test/callback';

        $this->client->request(Request::METHOD_GET, '/oauth/authorize/guest', $parameters);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_client', $this->json()['error']);
    }

    #[TestWith([null])]
    #[TestWith(['plain'])]
    public function testAuthorizationRequiresS256Pkce(?string $method): void
    {
        $this->startGuestSession();
        $parameters = $this->authorizationParameters('authenticated');
        if (null === $method) {
            unset($parameters['code_challenge'], $parameters['code_challenge_method']);
        } else {
            $parameters['code_challenge_method'] = $method;
        }

        $this->client->request(Request::METHOD_GET, '/oauth/authorize/guest', $parameters);

        self::assertResponseStatusCodeSame(400);
    }

    public function testCodeExchangeRejectsWrongVerifier(): void
    {
        $this->startGuestSession();

        $this->requestCodeExchange($this->authorizeGuest(), str_repeat('x', 64));

        self::assertResponseStatusCodeSame(400);
    }

    public function testAuthorizationCodeCannotBeReused(): void
    {
        $this->startGuestSession();
        $code = $this->authorizeGuest();
        $this->exchangeCode($code);

        $this->requestCodeExchange($code);

        self::assertResponseStatusCodeSame(400);
    }

    #[TestWith([null])]
    #[TestWith(['invalid'])]
    public function testMeRequiresBearerToken(?string $accessToken): void
    {
        if (null === $accessToken) {
            $this->client->request(Request::METHOD_GET, '/api/me');
        } else {
            $this->requestMe($accessToken);
        }

        self::assertResponseStatusCodeSame(401);
        self::assertStringContainsString('resource_metadata=', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));
    }

    public function testMeReturnsFullIdentityAndScopesWithoutCaching(): void
    {
        $email = str_repeat('u', 64).'@'.str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 56).'.test';
        $this->startGuestSession($email);
        $tokens = $this->exchangeCode($this->authorizeGuest());

        $this->requestMe($tokens['access_token']);

        self::assertResponseIsSuccessful();
        self::assertSame(['subject' => $email, 'scopes' => ['authenticated']], $this->json());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        foreach ([AuthorizationCode::class, AccessToken::class] as $entity) {
            self::assertSame(254, $entityManager->getClassMetadata($entity)->getFieldMapping('userIdentifier')->length);
        }
    }

    public function testMeRejectsTokenWithAlteredSignature(): void
    {
        $this->startGuestSession();
        $tokens = $this->exchangeCode($this->authorizeGuest());
        $parts = explode('.', $tokens['access_token']);
        self::assertCount(3, $parts);
        $parts[2][0] = 'A' === $parts[2][0] ? 'B' : 'A';

        $this->requestMe(implode('.', $parts));

        self::assertResponseStatusCodeSame(401);
    }

    public function testRefreshRotatesAndRevokesTokens(): void
    {
        $this->startGuestSession();
        $tokens = $this->exchangeCode($this->authorizeGuest());

        $this->requestRefresh($tokens['refresh_token']);
        self::assertResponseIsSuccessful();
        $refreshed = $this->json();
        self::assertIsString($refreshed['access_token'] ?? null);

        $this->requestMe($tokens['access_token']);
        self::assertResponseStatusCodeSame(401);
        $this->requestMe($refreshed['access_token']);
        self::assertResponseIsSuccessful();
        $this->requestRefresh($tokens['refresh_token']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testRefreshCannotAddRegisteredScope(): void
    {
        $this->startGuestSession();
        $tokens = $this->exchangeCode($this->authorizeGuest());

        $this->requestRefresh($tokens['refresh_token'], 'registered');

        self::assertResponseStatusCodeSame(400);
    }

    public function testPublishesOAuthMetadata(): void
    {
        $this->client->request(Request::METHOD_GET, '/.well-known/oauth-authorization-server');
        self::assertResponseIsSuccessful();
        $metadata = $this->json();
        self::assertSame('https://localhost', $metadata['issuer']);
        self::assertSame('https://localhost/oauth/authorize', $metadata['authorization_endpoint']);
        self::assertSame('https://localhost/oauth/token', $metadata['token_endpoint']);
        self::assertSame(['S256'], $metadata['code_challenge_methods_supported']);

        $this->client->request(Request::METHOD_GET, '/.well-known/oauth-protected-resource/api/me');
        self::assertResponseIsSuccessful();
        self::assertSame(['https://localhost'], $this->json()['authorization_servers']);
    }

    public function testExistingHealthEndpointRemainsPublic(): void
    {
        $this->client->request(Request::METHOD_GET, '/api/health');

        self::assertNotSame(401, $this->client->getResponse()->getStatusCode());
        self::assertNotSame(403, $this->client->getResponse()->getStatusCode());
    }

    private function startGuestSession(string $email = 'guest@example.test'): void
    {
        $this->registerOAuthClient();
        $provider = self::getContainer()->get(TemporaryUserProvider::class);
        $this->client->loginUser($provider->loadUserByIdentifier($email), 'low_trust');
    }

    private function authorizeGuest(): string
    {
        $this->requestAuthorization('authenticated');
        $this->client->followRedirect();

        return $this->codeFromRedirect();
    }

    private function requestRefresh(string $refreshToken, ?string $scope = null): void
    {
        $parameters = [
            'grant_type' => 'refresh_token',
            'client_id' => 'webapp',
            'refresh_token' => $refreshToken,
        ];
        if (null !== $scope) {
            $parameters['scope'] = $scope;
        }

        $this->client->request(Request::METHOD_POST, '/oauth/token', $parameters);
    }
}
