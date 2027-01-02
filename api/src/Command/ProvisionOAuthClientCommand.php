<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Command;

use League\Bundle\OAuth2ServerBundle\Manager\ClientManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\ValueObject\Grant;
use League\Bundle\OAuth2ServerBundle\ValueObject\RedirectUri;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function is_array;

/**
 * Registers the first-party OAuth client or updates its callback, grants and scopes.
 */
#[AsCommand(name: 'app:oauth:provision-client', description: 'Provision the public webapp OAuth client')]
final readonly class ProvisionOAuthClientCommand
{
    private const string CLIENT_ID = 'webapp';
    private const array GRANTS = ['authorization_code', 'refresh_token'];
    private const array SCOPES = ['authenticated', 'email', 'openid', 'registered'];

    public function __construct(
        private ClientManagerInterface $clients,
        #[Autowire('%env(default::OAUTH_WEBAPP_REDIRECT_URI)%')]
        private ?string $configuredRedirectUri,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The exact webapp callback URL (defaults to OAUTH_WEBAPP_REDIRECT_URI)')]
        ?string $redirectUri = null,
    ): int {
        $redirectUri ??= $this->configuredRedirectUri;
        if (null === $redirectUri || '' === $redirectUri) {
            $io->error('Pass a callback URL or set OAUTH_WEBAPP_REDIRECT_URI.');

            return Command::INVALID;
        }

        $url = parse_url($redirectUri);
        if (false === filter_var($redirectUri, FILTER_VALIDATE_URL)
            || !is_array($url)
            || isset($url['user'])
            || isset($url['pass'])
            || isset($url['fragment'])
            || !('https' === ($url['scheme'] ?? null)
            || ('http' === ($url['scheme'] ?? null) && 'localhost' === ($url['host'] ?? null)))
        ) {
            $io->error('Specify an HTTPS callback URL (HTTP is allowed for localhost), without credentials or a fragment.');

            return Command::INVALID;
        }

        $client = $this->clients->find(self::CLIENT_ID) ?? new Client('Webapp', self::CLIENT_ID, null);
        $grants = array_map(strval(...), $client->getGrants());
        $scopes = array_map(strval(...), $client->getScopes());
        $conflicts = array_filter([
            'inactive' => !$client->isActive(),
            'confidential' => $client->isConfidential(),
            'plain-text PKCE allowed' => $client->isPlainTextPkceAllowed(),
            'unexpected grants' => [] !== array_diff($grants, self::GRANTS),
            'unexpected scopes' => [] !== array_diff($scopes, self::SCOPES),
        ]);
        if ([] !== $conflicts) {
            $io->error('The webapp OAuth client conflicts with the requested registration ('.implode(', ', array_keys($conflicts)).'). No changes were made.');

            return Command::FAILURE;
        }

        $client->setRedirectUris(new RedirectUri($redirectUri));
        $client->setGrants(...array_map(static fn (string $grant): Grant => new Grant($grant), self::GRANTS));
        $client->setScopes(...array_map(static fn (string $scope): Scope => new Scope($scope), self::SCOPES));
        $this->clients->save($client);
        $io->success('Provisioned the public webapp OAuth client.');

        return Command::SUCCESS;
    }
}
