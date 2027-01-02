<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Health;

use Jazzfreunde\Api\Type\Enum\HealthStatusEnum;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function is_array;

/**
 * Checks whether the configured public OAuth callback responds without authorization parameters.
 */
final readonly class OAuthCallbackHealthCheck implements HealthCheckInterface
{
    public function __construct(
        #[Autowire(service: 'jazzfreunde.oauth_callback_http_client')]
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        #[Autowire('%env(default::OAUTH_WEBAPP_REDIRECT_URI)%')]
        private ?string $redirectUri,
    ) {}

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function checkHealth(): HealthStatusEnum
    {
        if (null === $this->redirectUri) {
            return HealthStatusEnum::Healthy;
        }

        $url = parse_url($this->redirectUri);
        if (!is_array($url)
            || 'https' !== ($url['scheme'] ?? null)
            || !isset($url['host'])
            || isset($url['user'])
            || isset($url['fragment'])
        ) {
            $this->logger->error('The OAuth callback health check requires a public HTTPS URL without credentials or a fragment.');

            return HealthStatusEnum::Unhealthy;
        }

        try {
            $response = $this->httpClient->request('GET', $this->redirectUri, [
                'max_redirects' => 0,
                'max_duration' => 2.0,
            ]);
            $status = $response->getStatusCode();
            $response->cancel();
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('The OAuth callback could not be reached.', ['exception_type' => $exception::class]);

            return HealthStatusEnum::Unhealthy;
        }

        if (200 <= $status && 300 > $status) {
            return HealthStatusEnum::Healthy;
        }

        $this->logger->error('The OAuth callback returned an unexpected status.', ['status_code' => $status]);

        return HealthStatusEnum::Unhealthy;
    }
}
