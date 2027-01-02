<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Service\Security\OAuth;

use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ResponseFactoryInterface;
use Symfony\Bridge\PsrHttpMessage\HttpFoundationFactoryInterface;
use Symfony\Bridge\PsrHttpMessage\HttpMessageFactoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Validator\ValidatorInterface;

use function is_string;

/**
 * Converts OIDC parameter violations and silent sign-in failures into OAuth error responses.
 */
final readonly class OidcAuthorizationRequestValidator
{
    public function __construct(
        private ValidatorInterface $validator,
        private AuthorizationServer $server,
        #[Autowire(service: 'league.oauth2_server.factory.psr_http')]
        private HttpMessageFactoryInterface $psrRequests,
        #[Autowire(service: 'league.oauth2_server.factory.http_foundation')]
        private HttpFoundationFactoryInterface $responses,
        private ResponseFactoryInterface $psrResponses,
    ) {}

    /**
     * Checks the OIDC query and the session requirement for silent sign-in.
     *
     * @param bool $authenticated Whether the required guest or registered session is authenticated
     *
     * @return null|Response An error response, or null to continue with OAuth authorization
     */
    public function rejectIfInvalid(Request $request, bool $authenticated): ?Response
    {
        $parameters = OidcAuthorizationParameters::fromQuery($request->query->all());
        $violations = $this->validator->validate($parameters);
        $violation = 0 === $violations->count() ? null : $violations->get(0);
        if ('redirectUri' === $violation?->getPropertyPath()) {
            return new JsonResponse([
                'error' => 'invalid_request',
                'error_description' => (string) $violation->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        }

        if (null === $violation && ('none' !== $parameters->prompt || $authenticated)) {
            return null;
        }

        try {
            // Only send the OIDC error to a callback that League has validated.
            $authorization = $this->server->validateAuthorizationRequest($this->psrRequests->createRequest($request));
        } catch (OAuthServerException $exception) {
            return $this->errorResponse($exception);
        }

        $error = $violation?->getConstraint()?->payload;
        $code = is_string($error) ? $error : (null === $violation ? 'login_required' : 'invalid_request');
        $description = (string) ($violation?->getMessage() ?? 'An authenticated session is required.');
        $exception = new OAuthServerException($description, 0, $code, redirectUri: $authorization->getRedirectUri());
        $state = $authorization->getState();
        if (null !== $state) {
            $exception->setPayload($exception->getPayload() + ['state' => $state]);
        }

        return $this->errorResponse($exception);
    }

    /**
     * Preserves League's error status, headers and redirect when converting to a Symfony response.
     */
    private function errorResponse(OAuthServerException $exception): Response
    {
        $response = $exception->generateHttpResponse($this->psrResponses->createResponse(), str_contains($exception->getRedirectUri() ?? '', '#'));

        return $this->responses->createResponse($response);
    }
}
