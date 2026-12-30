<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Security;

use Doctrine\ORM\EntityManagerInterface;
use Jazzfreunde\Api\Repository\OidcGuestIdentityRepository;
use Jazzfreunde\Api\Service\Security\UserProvider\TemporaryUserProvider;
use Jazzfreunde\UnitTest\OAuthWebTestCase;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Validator;
use League\Bundle\OAuth2ServerBundle\Model\AccessToken;
use League\Bundle\OAuth2ServerBundle\Model\AuthorizationCode;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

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

    /**
     * Checks that an error returned to the registered callback preserves state and contains no code.
     *
     * @param list<string>|string $value
     */
    #[TestWith(['prompt', 'none', 'login_required'])]
    #[TestWith(['request', 'request-object', 'request_not_supported'])]
    #[TestWith(['request_uri', 'https://webapp.example.test/request', 'request_uri_not_supported'])]
    #[TestWith(['max_age', '0', 'invalid_request'])]
    #[TestWith(['nonce', ['unexpected'], 'invalid_request'])]
    public function testOidcAuthorizationReturnsErrorsWithoutPromptingForLogin(string $name, array|string $value, string $error): void
    {
        $this->registerOAuthClient();
        $parameters = $this->authorizationParameters('openid') + [$name => $value];
        $this->client->request(Request::METHOD_GET, '/oauth/authorize/guest', $parameters);

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::CALLBACK.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        self::assertSame($error, $query['error'] ?? null);
        self::assertSame($parameters['state'], $query['state'] ?? null);
        self::assertArrayNotHasKey('code', $query);
    }

    /**
     * Requires a local error even when another OIDC parameter would otherwise produce a redirect.
     */
    public function testOidcAuthorizationRejectsCallbackWithFragmentBeforeOtherParameters(): void
    {
        $this->registerOAuthClient();
        $parameters = $this->authorizationParameters('openid') + ['request' => 'request-object'];
        $parameters['redirect_uri'] .= '#fragment';

        $this->client->request(Request::METHOD_GET, '/oauth/authorize/guest', $parameters);

        self::assertResponseStatusCodeSame(400);
        self::assertSame([
            'error' => 'invalid_request',
            'error_description' => 'A redirect URI without a fragment is required.',
        ], $this->json());
    }

    /**
     * Checks that a silent sign-in request cannot send an error to an unregistered callback.
     */
    public function testOidcAuthorizationDoesNotSendErrorsToAnUnregisteredCallback(): void
    {
        $this->registerOAuthClient();
        $parameters = $this->authorizationParameters('openid') + ['prompt' => 'none'];
        $parameters['redirect_uri'] = 'https://other.example.test/callback';

        $this->client->request(Request::METHOD_GET, '/oauth/authorize/guest', $parameters);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('invalid_client', $this->json()['error']);
    }

    /**
     * Checks that silent sign-in returns a redeemable code when the required session already exists.
     */
    public function testOidcCanAuthorizeAnExistingSessionWithoutPrompting(): void
    {
        $this->startGuestSession();
        $this->client->request(Request::METHOD_GET, '/oauth/authorize/guest', $this->authorizationParameters('openid') + ['prompt' => 'none']);

        $code = $this->codeFromRedirect();
        $tokens = $this->exchangeCode($code);
        self::assertArrayHasKey('id_token', $tokens);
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
    public function testResourceRequiresBearerToken(?string $accessToken): void
    {
        if (null === $accessToken) {
            $this->client->request(Request::METHOD_GET, self::PROTECTED_RESOURCE);
        } else {
            $this->requestProtectedResource($accessToken);
        }

        self::assertResponseStatusCodeSame(401);
        self::assertStringStartsWith('Bearer', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));
    }

    public function testAccessTokenSupportsFullLengthEmailAddresses(): void
    {
        $email = str_repeat('u', 64).'@'.str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 56).'.test';
        $this->startGuestSession($email);
        $tokens = $this->exchangeCode($this->authorizeGuest());

        self::assertArrayNotHasKey('id_token', $tokens);
        $this->requestProtectedResource($tokens['access_token']);

        self::assertResponseIsSuccessful();
        self::assertSame(['subject' => $email, 'scopes' => ['authenticated']], $this->json());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        foreach ([AuthorizationCode::class, AccessToken::class] as $entity) {
            self::assertSame(254, $entityManager->getClassMetadata($entity)->getFieldMapping('userIdentifier')->length);
        }
    }

    public function testResourceRejectsTokenWithAlteredSignature(): void
    {
        $this->startGuestSession();
        $tokens = $this->exchangeCode($this->authorizeGuest());
        $parts = explode('.', $tokens['access_token']);
        self::assertCount(3, $parts);
        $parts[2][0] = 'A' === $parts[2][0] ? 'B' : 'A';

        $this->requestProtectedResource(implode('.', $parts));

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

        $this->requestProtectedResource($tokens['access_token']);
        self::assertResponseStatusCodeSame(401);
        $this->requestProtectedResource($refreshed['access_token']);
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
        self::assertSame(self::APP_URL, $metadata['issuer']);
        self::assertSame(self::APP_URL.'/oauth/authorize', $metadata['authorization_endpoint']);
        self::assertSame(self::APP_URL.'/oauth/token', $metadata['token_endpoint']);
        self::assertSame(['S256'], $metadata['code_challenge_methods_supported']);
    }

    /**
     * Checks that the issuer is independent of the request host and the published key matches the ID token.
     */
    public function testOidcDiscoveryPublishesTheKeyThatSignsIdTokens(): void
    {
        $this->startGuestSession();
        $this->client->request(Request::METHOD_GET, '/.well-known/openid-configuration', server: ['HTTP_HOST' => 'proxy.example.test']);
        self::assertResponseIsSuccessful();
        $metadata = $this->json();
        self::assertSame(self::APP_URL, $metadata['issuer']);
        self::assertSame(self::APP_URL.'/oauth/token', $metadata['token_endpoint']);
        self::assertSame(self::APP_URL.'/oauth/jwks', $metadata['jwks_uri']);
        self::assertSame(['code'], $metadata['response_types_supported']);
        self::assertSame(['RS256'], $metadata['id_token_signing_alg_values_supported']);
        self::assertArrayNotHasKey('userinfo_endpoint', $metadata);

        $this->client->request(Request::METHOD_GET, '/oauth/jwks');
        self::assertResponseIsSuccessful();
        $keys = $this->json()['keys'];
        self::assertIsArray($keys);
        self::assertCount(1, $keys);
        $key = $keys[0];
        self::assertIsArray($key);
        self::assertSame('RSA', $key['kty']);
        self::assertArrayNotHasKey('d', $key);
        $publicKey = getenv('OAUTH_PUBLIC_KEY');
        self::assertIsString($publicKey);
        self::assertNotEmpty($publicKey);
        $rsa = openssl_pkey_get_public($publicKey);
        self::assertNotFalse($rsa);
        $details = openssl_pkey_get_details($rsa);
        self::assertIsArray($details);
        $components = $details['rsa'] ?? null;
        self::assertIsArray($components);
        self::assertIsString($components['n'] ?? null);
        self::assertIsString($components['e'] ?? null);
        $encoder = new JoseEncoder();
        self::assertSame($encoder->base64UrlEncode($components['n']), $key['n']);
        self::assertSame($encoder->base64UrlEncode($components['e']), $key['e']);

        $tokens = $this->exchangeCode($this->authorizeGuest('openid'));
        $idToken = $this->parseIdToken($tokens['id_token'] ?? null);
        self::assertSame($key['kid'], $idToken->headers()->get('kid'));
        self::assertTrue((new Validator())->validate($idToken, new SignedWith(new Sha256(), InMemory::plainText($publicKey))));
        self::assertSame($metadata['issuer'], $idToken->claims()->get('iss'));
        self::assertSame(['webapp'], $idToken->claims()->get('aud'));
        self::assertFalse($idToken->claims()->has('email'));
        self::assertFalse($idToken->claims()->has('nonce'));
    }

    /**
     * Redeems codes out of order to check that nonce values follow the code while the guest subject stays fixed.
     */
    public function testOidcGuestSubjectIsStableAndNonceBelongsToTheRedeemedCode(): void
    {
        $email = 'guest@example.test';
        $this->startGuestSession($email);
        $guests = self::getContainer()->get(OidcGuestIdentityRepository::class);
        $subjectBeforeAuthorization = $guests->findSubjectForEmail($email);
        self::assertNull($subjectBeforeAuthorization);

        $firstCode = $this->authorizeGuest('openid email', 'first-nonce');
        $secondCode = $this->authorizeGuest('openid email', 'second-nonce');

        $this->requestCodeExchange($firstCode, str_repeat('x', 64));
        self::assertResponseStatusCodeSame(400);
        self::assertArrayNotHasKey('id_token', $this->json());

        $secondTokens = $this->exchangeCode($secondCode);
        $firstTokens = $this->exchangeCode($firstCode);
        $second = $this->parseIdToken($secondTokens['id_token'] ?? null);
        $first = $this->parseIdToken($firstTokens['id_token'] ?? null);
        $subject = $first->claims()->get('sub');
        self::assertIsString($subject);
        self::assertTrue(Uuid::isValid($subject));
        self::assertSame($subject, $guests->findSubjectForEmail($email));
        self::assertSame($subject, $second->claims()->get('sub'));
        self::assertSame('first-nonce', $first->claims()->get('nonce'));
        self::assertSame('second-nonce', $second->claims()->get('nonce'));
        self::assertSame($email, $first->claims()->get('email'));
        self::assertTrue($first->claims()->get('email_verified'));
        self::assertSame([], $first->claims()->get('roles'));

        $this->requestProtectedResource($first->toString());
        self::assertResponseStatusCodeSame(401);
        $this->requestRefresh($firstTokens['refresh_token']);
        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('id_token', $this->json());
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

    /**
     * Obtains an authorization code using the active verification-code session.
     */
    private function authorizeGuest(string $scope = 'authenticated', ?string $nonce = null): string
    {
        $this->requestAuthorization($scope, $nonce);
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
