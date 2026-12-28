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
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * @internal
 *
 * @coversNothing
 */
final class OAuthLoginTest extends OAuthWebTestCase
{
    private const string EMAIL = 'member@example.test';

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
    }

    public function testVerificationCodeResumesAuthorizationWithoutGrantingRegisteredAccess(): void
    {
        $this->requestAuthorization('authenticated');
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
        $this->requestMe($tokens['access_token']);
        self::assertResponseIsSuccessful();
        $token = self::getContainer()->get(TokenStorageInterface::class)->getToken();
        self::assertNotNull($token);
        self::assertInstanceOf(TemporaryUser::class, $token->getUser());
        self::assertNotContains('ROLE_ADMIN', $token->getRoleNames());

        $this->requestAuthorization('registered');
        $this->client->followRedirect();
        self::assertResponseRedirects('/session/login');
    }

    public function testLoginLinkResumesAuthorizationAndGrantsRegisteredAccess(): void
    {
        $this->requestAuthorization('registered');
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
        $this->requestMe($tokens['access_token']);
        self::assertResponseIsSuccessful();
        self::assertSame(['subject' => self::EMAIL, 'scopes' => ['registered']], $this->json());
        $token = self::getContainer()->get(TokenStorageInterface::class)->getToken();
        self::assertNotNull($token);
        self::assertContains('ROLE_ADMIN', $token->getRoleNames());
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
