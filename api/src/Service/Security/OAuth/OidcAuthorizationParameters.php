<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Security\OAuth;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Holds raw OIDC query values so Symfony can report malformed values as violations.
 *
 * The callback group runs first because malformed redirect URIs must receive a direct response.
 */
#[Exclude]
#[Assert\GroupSequence(['callback', 'OidcAuthorizationParameters'])]
final readonly class OidcAuthorizationParameters
{
    private const string REDIRECT_ERROR = 'A redirect URI without a fragment is required.';
    private const string NONCE_ERROR = 'The nonce is invalid.';

    private function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(message: self::REDIRECT_ERROR),
            new Assert\Type(type: 'string', message: self::REDIRECT_ERROR),
            new Assert\Regex(pattern: '/#/', match: false, message: self::REDIRECT_ERROR),
        ], groups: ['callback'])]
        public mixed $redirectUri,
        #[Assert\IsNull(message: 'Request objects are not supported.', payload: 'request_not_supported')]
        public mixed $request,
        #[Assert\IsNull(message: 'Request URIs are not supported.', payload: 'request_uri_not_supported')]
        public mixed $requestUri,
        #[Assert\IsNull(message: 'The claims parameter is not supported.')]
        public mixed $claims,
        #[Assert\IsNull(message: 'The max_age parameter is not supported.')]
        public mixed $maxAge,
        #[Assert\IsNull(message: 'ID token hints are not supported.')]
        public mixed $idTokenHint,
        #[Assert\Choice(choices: ['query'], message: 'Only query response mode is supported.')]
        public mixed $responseMode,
        #[Assert\Choice(choices: ['none'], message: 'Only prompt=none is supported.')]
        public mixed $prompt,
        #[Assert\Sequentially([
            new Assert\Type(type: 'string', message: self::NONCE_ERROR),
            new Assert\Length(
                min: 1,
                max: 1024,
                charset: 'UTF-8',
                minMessage: self::NONCE_ERROR,
                maxMessage: self::NONCE_ERROR,
                charsetMessage: self::NONCE_ERROR,
                countUnit: Assert\Length::COUNT_BYTES,
            ),
        ])]
        public mixed $nonce,
    ) {}

    /**
     * Copies only OIDC parameters and represents absent parameters as null.
     *
     * @param array<string, mixed> $query
     */
    public static function fromQuery(array $query): self
    {
        return new self(
            redirectUri: $query['redirect_uri'] ?? null,
            request: $query['request'] ?? null,
            requestUri: $query['request_uri'] ?? null,
            claims: $query['claims'] ?? null,
            maxAge: $query['max_age'] ?? null,
            idTokenHint: $query['id_token_hint'] ?? null,
            responseMode: $query['response_mode'] ?? null,
            prompt: $query['prompt'] ?? null,
            nonce: $query['nonce'] ?? null,
        );
    }
}
