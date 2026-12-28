<?php

declare(strict_types=1);

namespace Jazzfreunde\UnitTest;

use Jazzfreunde\UnitTest\Trait\SetupDatabaseTrait;
use League\Bundle\OAuth2ServerBundle\Manager\ClientManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\ValueObject\Grant;
use League\Bundle\OAuth2ServerBundle\ValueObject\RedirectUri;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shared client setup and requests for OAuth browser tests.
 *
 * @internal
 */
abstract class OAuthWebTestCase extends WebTestCase
{
    use SetupDatabaseTrait;

    protected const string CALLBACK = 'https://webapp.example.test/callback';
    protected const string VERIFIER = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-._~';

    protected KernelBrowser $client;

    /** @var array<string, array{env: mixed, server: mixed, process: false|string}> */
    private static array $originalEnvironment = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if (false === $key || !openssl_pkey_export($key, $privateKey) || false === $details = openssl_pkey_get_details($key)) {
            throw new RuntimeException('Unable to generate temporary OAuth test keys.');
        }
        if (!\is_string($privateKey) || !\is_string($details['key'] ?? null)) {
            throw new RuntimeException('Unable to read temporary OAuth test keys.');
        }

        foreach ([
            'OAUTH_PRIVATE_KEY' => $privateKey,
            'OAUTH_PUBLIC_KEY' => $details['key'],
            'OAUTH_PASSPHRASE' => '',
            'OAUTH_ENCRYPTION_KEY' => bin2hex(random_bytes(32)),
            'OAUTH_FIRST_PARTY_CLIENT_ID' => 'webapp',
            'OAUTH_ISSUER' => 'https://localhost',
        ] as $name => $value) {
            self::$originalEnvironment[$name] = [
                'env' => $_ENV[$name] ?? null,
                'server' => $_SERVER[$name] ?? null,
                'process' => getenv($name),
            ];
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv($name.'='.$value);
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$originalEnvironment as $name => $original) {
            if (null === $original['env']) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $original['env'];
            }
            if (null === $original['server']) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $original['server'];
            }
            false === $original['process'] ? putenv($name) : putenv($name.'='.$original['process']);
        }
        self::$originalEnvironment = [];

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    protected function registerOAuthClient(): void
    {
        $this->initDatabase($this->client->getKernel());

        $oauthClient = new Client('Webapp', 'webapp', null);
        $oauthClient->setRedirectUris(new RedirectUri(self::CALLBACK));
        $oauthClient->setGrants(new Grant('authorization_code'), new Grant('refresh_token'));
        $oauthClient->setScopes(new Scope('authenticated'), new Scope('registered'));
        self::getContainer()->get(ClientManagerInterface::class)->save($oauthClient);
    }

    /** @return array<string, string> */
    protected function authorizationParameters(string $scope): array
    {
        return [
            'response_type' => 'code',
            'client_id' => 'webapp',
            'redirect_uri' => self::CALLBACK,
            'scope' => $scope,
            'state' => 'test-state',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ];
    }

    protected function requestAuthorization(string $scope): void
    {
        $this->client->request(Request::METHOD_GET, '/oauth/authorize', $this->authorizationParameters($scope));
        self::assertResponseRedirects();
    }

    protected function codeFromRedirect(): string
    {
        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::CALLBACK.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        self::assertSame('test-state', $params['state'] ?? null);
        self::assertIsString($params['code'] ?? null);

        return $params['code'];
    }

    protected function requestCodeExchange(string $code, string $verifier = self::VERIFIER): void
    {
        $this->client->request(Request::METHOD_POST, '/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => 'webapp',
            'redirect_uri' => self::CALLBACK,
            'code' => $code,
            'code_verifier' => $verifier,
        ]);
    }

    /** @return array{access_token: string, refresh_token: string} */
    protected function exchangeCode(string $code): array
    {
        $this->requestCodeExchange($code);
        self::assertResponseIsSuccessful();
        $tokens = $this->json();
        self::assertIsString($tokens['access_token'] ?? null);
        self::assertIsString($tokens['refresh_token'] ?? null);

        return ['access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token']];
    }

    protected function requestMe(string $accessToken): void
    {
        $this->client->request(Request::METHOD_GET, '/api/me', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$accessToken]);
    }

    /** @return array<array-key, mixed> */
    protected function json(): array
    {
        $response = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        if (!\is_array($response)) {
            throw new RuntimeException('Expected a JSON object.');
        }

        return $response;
    }
}
