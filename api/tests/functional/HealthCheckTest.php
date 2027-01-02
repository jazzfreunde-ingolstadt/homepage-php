<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests;

use Doctrine\DBAL\Connection;
use Jazzfreunde\Api\Type\Enum\KnownMailHandleEnum;
use Jazzfreunde\UnitTest\Trait\SetupDatabaseTrait;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Verifies that the configured OAuth callback contributes to API health.
 *
 * @internal
 *
 * @coversNothing
 */
final class HealthCheckTest extends WebTestCase
{
    use SetupDatabaseTrait;

    private const string CALLBACK = 'https://webapp.example.test/oauth/callback';

    /** @param array<string, int|string> $responseInfo */
    #[WithEnvironmentVariable('OAUTH_WEBAPP_REDIRECT_URI', self::CALLBACK)]
    #[TestWith([['http_code' => 200], 200, 'healthy'])]
    #[TestWith([['http_code' => 400], 503, 'unhealthy'])]
    #[TestWith([['http_code' => 302, 'redirect_url' => 'https://example.test/'], 503, 'unhealthy'])]
    #[TestWith([['http_code' => 404], 503, 'unhealthy'])]
    #[TestWith([['http_code' => 503], 503, 'unhealthy'])]
    #[TestWith([['error' => 'Connection timed out'], 503, 'unhealthy'])]
    public function testReportsCallbackHealth(array $responseInfo, int $statusCode, string $status): void
    {
        $client = self::createClient();
        $this->initDatabase($client->getKernel());
        $connection = self::getContainer()->get(Connection::class);
        foreach (KnownMailHandleEnum::cases() as $handle) {
            $connection->insert('known_mails', ['handle' => $handle->value, 'address' => $handle->value.'@example.test']);
        }

        $httpClient = new MockHttpClient(
            static function (string $method, string $url, array $options) use ($responseInfo): MockResponse {
                self::assertSame('GET', $method);
                self::assertSame(self::CALLBACK, $url);
                self::assertSame(0, $options['max_redirects']);

                return new MockResponse(info: $responseInfo);
            },
        );
        self::getContainer()->set('jazzfreunde.oauth_callback_http_client', $httpClient);

        $client->request('GET', '/api/health');

        self::assertResponseStatusCodeSame($statusCode);
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame($status, $payload['status']);
        self::assertSame(1, $httpClient->getRequestsCount());
    }
}
