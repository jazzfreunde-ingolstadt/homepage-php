<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Security;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Jazzfreunde\Api\Entity\Security\Role;
use Jazzfreunde\Api\Entity\Security\TemporaryUser;
use Jazzfreunde\Api\Entity\Security\User;
use Jazzfreunde\Api\Type\Primitive\Email;
use Jazzfreunde\Api\Type\Primitive\HexToken;
use Jazzfreunde\UnitTest\Fixtures\KnownEmailsFixture;
use Jazzfreunde\UnitTest\OAuthWebTestCase;
use Lcobucci\JWT\Token\RegisteredClaims;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @internal
 *
 * @coversNothing
 */
final class OAuthLoginTest extends OAuthWebTestCase
{
    private const string EMAIL = 'member@example.test';

    private string $registeredSubject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOAuthClient();
        $role = new Role();
        $role->name = 'ROLE_ADMIN';
        $member = new User();
        $member->email = new Email(self::EMAIL);
        $member->token = new HexToken('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa');
        $member->roles = new ArrayCollection([$role]);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        (new KnownEmailsFixture())->load($entityManager);
        $entityManager->persist($role);
        $entityManager->persist($member);
        $entityManager->flush();
        self::assertNotNull($member->uuid);
        $this->registeredSubject = $member->uuid->toRfc4122();
    }

    /**
     * Checks that signing in with a verification code never grants account roles for the same email.
     */
    public function testVerificationCodeResumesAuthorizationWithoutGrantingRegisteredAccess(): void
    {
        $this->requestAuthorization('openid email authenticated', 'guest-login-nonce');
        $this->client->followRedirect();
        self::assertResponseRedirects('/verification/login');

        $crawler = $this->client->followRedirect();
        $form = $crawler->selectButton('Sende mir einen Code')->form();
        $form['email'] = self::EMAIL;
        $crawler = $this->client->submit($form);
        self::assertResponseIsSuccessful();
        $email = $this->emailBody();

        $form = $crawler->selectButton('Fortfahren')->form();
        $form['code'] = trim($email->filter('code')->text());
        $this->client->submit($form);
        self::assertResponseRedirects();
        self::assertStringContainsString('/oauth/authorize/guest?', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        $tokens = $this->exchangeCode($this->codeFromRedirect());
        $claims = $this->parseIdToken($tokens['id_token'] ?? null)->claims();
        self::assertSame(self::EMAIL, $claims->get('email'));
        self::assertSame('guest-login-nonce', $claims->get('nonce'));
        self::assertNotSame($this->registeredSubject, $claims->get('sub'));
        self::assertSame([], $claims->get('roles'));
        $this->requestProtectedResource($tokens['access_token']);
        self::assertResponseIsSuccessful();
        $token = self::getContainer()->get(TokenStorageInterface::class)->getToken();
        self::assertNotNull($token);
        self::assertInstanceOf(TemporaryUser::class, $token->getUser());
        self::assertNotContains('ROLE_ADMIN', $token->getRoleNames());

        $this->requestAuthorization('openid registered');
        $this->client->followRedirect();
        self::assertResponseRedirects('/session/login');
    }

    /**
     * Checks that signing in with a login link uses the account UUID and roles.
     */
    public function testLoginLinkResumesAuthorizationAndGrantsRegisteredAccess(): void
    {
        $this->requestAuthorization('openid email registered', 'registered-login-nonce');
        $this->client->followRedirect();
        self::assertResponseRedirects('/session/login');

        $crawler = $this->client->followRedirect();
        $form = $crawler->selectButton('Sende mir einen Link')->form();
        $form['email'] = self::EMAIL;
        $this->client->submit($form);
        self::assertResponseRedirects('/session/requested');
        $loginLink = $this->emailBody()->selectLink('Login')->attr('href');
        self::assertIsString($loginLink);

        $crawler = $this->client->request(Request::METHOD_GET, $loginLink);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Fortfahren')->form());
        self::assertResponseRedirects();
        self::assertStringContainsString('/oauth/authorize/registered?', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        $tokens = $this->exchangeCode($this->codeFromRedirect());
        $claims = $this->parseIdToken($tokens['id_token'] ?? null)->claims();
        self::assertSame($this->registeredSubject, $claims->get('sub'));
        self::assertSame(self::EMAIL, $claims->get('email'));
        self::assertSame('registered-login-nonce', $claims->get('nonce'));
        self::assertSame(['ROLE_ADMIN'], $claims->get('roles'));
        self::assertSame($this->registeredSubject, $this->parseIdToken($tokens['access_token'])->claims()->get(RegisteredClaims::SUBJECT));
        $this->requestProtectedResource($tokens['access_token']);
        self::assertResponseIsSuccessful();
        self::assertSame(['subject' => self::EMAIL, 'scopes' => ['openid', 'email', 'registered']], $this->json());
        $token = self::getContainer()->get(TokenStorageInterface::class)->getToken();
        self::assertNotNull($token);
        self::assertContains('ROLE_ADMIN', $token->getRoleNames());
    }

    public function testRefreshWithoutRegisteredScopeDoesNotGrantAccountRoles(): void
    {
        $tokens = $this->issueRegisteredTokens('authenticated registered');

        $this->client->request(Request::METHOD_POST, '/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => 'webapp',
            'refresh_token' => $tokens['refresh_token'],
            'scope' => 'authenticated',
        ]);
        self::assertResponseIsSuccessful();
        $accessToken = $this->json()['access_token'] ?? null;
        self::assertIsString($accessToken);
        self::assertSame($this->registeredSubject, $this->parseIdToken($accessToken)->claims()->get(RegisteredClaims::SUBJECT));

        $this->requestProtectedResource($accessToken);
        self::assertResponseIsSuccessful();
        self::assertSame(['subject' => self::EMAIL, 'scopes' => ['authenticated']], $this->json());
        $token = self::getContainer()->get(TokenStorageInterface::class)->getToken();
        self::assertNotNull($token);
        self::assertInstanceOf(TemporaryUser::class, $token->getUser());
        self::assertNotContains('ROLE_ADMIN', $token->getRoleNames());
    }

    public function testDeletedAccountCannotRefreshItsGrant(): void
    {
        $tokens = $this->issueRegisteredTokens('registered');
        $entities = self::getContainer()->get(EntityManagerInterface::class);
        $account = $entities->find(User::class, Uuid::fromRfc4122($this->registeredSubject));
        self::assertNotNull($account);
        $entities->remove($account);
        $entities->flush();

        $this->client->request(Request::METHOD_POST, '/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => 'webapp',
            'refresh_token' => $tokens['refresh_token'],
        ]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_grant', $this->json()['error']);

        $this->requestProtectedResource($tokens['access_token']);
        self::assertResponseStatusCodeSame(401);
    }

    /** @return array{access_token: string, refresh_token: string, id_token?: string} */
    private function issueRegisteredTokens(string $scope): array
    {
        $account = self::getContainer()->get(EntityManagerInterface::class)->find(User::class, Uuid::fromRfc4122($this->registeredSubject));
        self::assertNotNull($account);
        $this->client->loginUser($account, 'main');
        $this->requestAuthorization($scope);
        $this->client->followRedirect();

        return $this->exchangeCode($this->codeFromRedirect());
    }

    private function emailBody(): Crawler
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $message);
        $html = $message->getHtmlBody();
        self::assertIsString($html);

        return new Crawler($html);
    }
}
