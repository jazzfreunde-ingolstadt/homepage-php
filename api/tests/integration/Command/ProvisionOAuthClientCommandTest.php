<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Command;

use Doctrine\ORM\EntityManagerInterface;
use Jazzfreunde\UnitTest\Trait\SetupDatabaseTrait;
use League\Bundle\OAuth2ServerBundle\Manager\ClientManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\ValueObject\Grant;
use League\Bundle\OAuth2ServerBundle\ValueObject\RedirectUri;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @internal
 *
 * @coversNothing
 */
final class ProvisionOAuthClientCommandTest extends KernelTestCase
{
    use SetupDatabaseTrait;

    private const string CALLBACK = 'https://webapp.example.test/oauth/callback';

    private CommandTester $command;
    private ClientManagerInterface $clients;

    protected function setUp(): void
    {
        parent::setUp();

        $kernel = self::bootKernel();
        $this->initDatabase($kernel);
        $this->clients = self::getContainer()->get(ClientManagerInterface::class);
        $this->command = new CommandTester((new Application($kernel))->find('app:oauth:provision-client'));
    }

    #[TestWith([self::CALLBACK])]
    #[TestWith(['http://localhost:3000/oauth-review'])]
    public function testCreatesPublicClientAndCanBeRunAgain(string $callback): void
    {
        for ($run = 0; $run < 2; ++$run) {
            self::assertSame(Command::SUCCESS, $this->command->execute(['redirect-uri' => $callback]), $this->command->getDisplay());
            self::getContainer()->get(EntityManagerInterface::class)->clear();
        }

        self::assertCount(1, $this->clients->list(null));
        $client = $this->clients->find('webapp');
        self::assertNotNull($client);
        self::assertTrue($client->isActive());
        self::assertFalse($client->isConfidential());
        self::assertFalse($client->isPlainTextPkceAllowed());
        self::assertSame([$callback], array_map(strval(...), $client->getRedirectUris()));
        self::assertEqualsCanonicalizing(['authorization_code', 'refresh_token'], array_map(strval(...), $client->getGrants()));
        self::assertEqualsCanonicalizing(['openid', 'email', 'authenticated', 'registered'], array_map(strval(...), $client->getScopes()));
    }

    public function testAddsMissingGrantsAndScopesToExistingClient(): void
    {
        $client = new Client('Existing webapp', 'webapp', null);
        $client->setRedirectUris(new RedirectUri(self::CALLBACK));
        $client->setGrants(new Grant('authorization_code'));
        $client->setScopes(new Scope('openid'), new Scope('authenticated'));
        $this->clients->save($client);

        self::assertSame(Command::SUCCESS, $this->command->execute(['redirect-uri' => self::CALLBACK]), $this->command->getDisplay());
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $persisted = $this->clients->find('webapp');
        self::assertNotNull($persisted);
        self::assertSame('Existing webapp', $persisted->getName());
        self::assertEqualsCanonicalizing(['authorization_code', 'refresh_token'], array_map(strval(...), $persisted->getGrants()));
        self::assertEqualsCanonicalizing(['openid', 'email', 'authenticated', 'registered'], array_map(strval(...), $persisted->getScopes()));
    }

    public function testReplacesAllExistingCallbacksWithoutRecreatingTheClient(): void
    {
        self::assertSame(Command::SUCCESS, $this->command->execute(['redirect-uri' => self::CALLBACK]));
        $client = $this->clients->find('webapp');
        self::assertInstanceOf(Client::class, $client);
        $client->setName('Existing webapp');
        $client->setRedirectUris(new RedirectUri(self::CALLBACK), new RedirectUri('https://webapp.example.test/old-callback'));
        $this->clients->save($client);

        $newCallback = 'https://webapp.example.test/new-callback';
        self::assertSame(Command::SUCCESS, $this->command->execute(['redirect-uri' => $newCallback]), $this->command->getDisplay());
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $persisted = $this->clients->find('webapp');
        self::assertNotNull($persisted);
        self::assertSame('Existing webapp', $persisted->getName());
        self::assertSame([$newCallback], array_map(strval(...), $persisted->getRedirectUris()));
    }

    #[WithEnvironmentVariable('OAUTH_WEBAPP_REDIRECT_URI', self::CALLBACK)]
    public function testUsesConfiguredCallbackWhenNoArgumentIsPassed(): void
    {
        self::assertSame(Command::SUCCESS, $this->command->execute([]), $this->command->getDisplay());
        $client = $this->clients->find('webapp');
        self::assertNotNull($client);
        self::assertSame([self::CALLBACK], array_map(strval(...), $client->getRedirectUris()));
    }

    #[WithEnvironmentVariable('OAUTH_WEBAPP_REDIRECT_URI', 'http://webapp.example.test/callback')]
    public function testRejectsAnUnsuitableConfiguredCallback(): void
    {
        self::assertSame(Command::INVALID, $this->command->execute([]));
        self::assertNull($this->clients->find('webapp'));
    }

    #[WithEnvironmentVariable('OAUTH_WEBAPP_REDIRECT_URI')]
    public function testRequiresAnExplicitOrConfiguredCallback(): void
    {
        self::assertSame(Command::INVALID, $this->command->execute([]));
        self::assertStringContainsString('OAUTH_WEBAPP_REDIRECT_URI', $this->command->getDisplay());
        self::assertNull($this->clients->find('webapp'));
    }

    /** @param non-empty-string $callback */
    #[TestWith(['https://webapp.example.test/old-callback', false])]
    #[TestWith([self::CALLBACK, true, 'client_credentials'])]
    #[TestWith([self::CALLBACK, true, null, 'unexpected'])]
    public function testLeavesConflictingRegistrationUnchanged(
        string $callback,
        bool $active,
        ?string $unexpectedGrant = null,
        ?string $unexpectedScope = null,
    ): void {
        $client = new Client('Existing webapp', 'webapp', null);
        $client->setRedirectUris(new RedirectUri($callback));
        $grants = [new Grant('authorization_code')];
        if (null !== $unexpectedGrant && '' !== $unexpectedGrant) {
            $grants[] = new Grant($unexpectedGrant);
        }
        $client->setGrants(...$grants);
        $scopes = [new Scope('openid'), new Scope('authenticated')];
        if (null !== $unexpectedScope && '' !== $unexpectedScope) {
            $scopes[] = new Scope($unexpectedScope);
        }
        $client->setScopes(...$scopes);
        $client->setActive($active);
        $this->clients->save($client);

        self::assertSame(Command::FAILURE, $this->command->execute(['redirect-uri' => self::CALLBACK]));
        self::assertStringContainsString('No changes were made', $this->command->getDisplay());
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $persisted = $this->clients->find('webapp');
        self::assertNotNull($persisted);
        self::assertSame([$callback], array_map(strval(...), $persisted->getRedirectUris()));
        self::assertSame($active, $persisted->isActive());
        self::assertSame(array_map(strval(...), $grants), array_map(strval(...), $persisted->getGrants()));
        self::assertSame(array_map(strval(...), $scopes), array_map(strval(...), $persisted->getScopes()));
    }

    #[TestWith(['http://webapp.example.test/callback'])]
    #[TestWith(['https://webapp.example.test/callback#fragment'])]
    #[TestWith(['https://user@webapp.example.test/callback'])]
    public function testRejectsUnsuitableCallbackBeforeCreatingClient(string $callback): void
    {
        self::assertSame(Command::INVALID, $this->command->execute(['redirect-uri' => $callback]));
        self::assertNull($this->clients->find('webapp'));
    }
}
