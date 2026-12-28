<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Event;

use Jazzfreunde\Api\Event\OAuthAuthorizationListener;
use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @internal
 *
 * @coversNothing
 */
final class OAuthAuthorizationListenerTest extends TestCase
{
    /**
     * @param non-empty-string       $clientId
     * @param list<non-empty-string> $scopes
     */
    #[TestWith(['webapp', null, 'S256', ['authenticated'], 'oauth2_authorize_guest', true], 'guest scope approved')]
    #[TestWith(['webapp', null, 'S256', ['registered'], 'oauth2_authorize_registered', true], 'registered scope approved')]
    #[TestWith(['webapp', null, 'S256', ['authenticated', 'registered'], 'oauth2_authorize_guest', false], 'registered scope denied on guest route')]
    #[TestWith(['other', null, 'S256', ['authenticated'], 'oauth2_authorize_guest', false], 'other client denied')]
    #[TestWith(['webapp', 'test-secret', 'S256', ['authenticated'], 'oauth2_authorize_guest', false], 'confidential client denied')]
    #[TestWith(['webapp', null, 'plain', ['authenticated'], 'oauth2_authorize_guest', false], 'plain PKCE denied')]
    #[TestWith(['webapp', null, null, ['authenticated'], 'oauth2_authorize_guest', false], 'missing PKCE denied')]
    #[TestWith(['webapp', null, 'S256', [], 'oauth2_authorize_guest', false], 'empty scope denied')]
    public function testResolvesAuthorization(
        string $clientId,
        ?string $secret,
        ?string $challengeMethod,
        array $scopes,
        string $route,
        bool $approved,
    ): void {
        $requests = new RequestStack();
        $requests->push(new Request(attributes: ['_route' => $route]));
        $authorization = new AuthorizationRequest();
        if (null !== $challengeMethod) {
            $authorization->setCodeChallengeMethod($challengeMethod);
        }
        $requestedScopes = [];
        foreach ($scopes as $scope) {
            $requestedScopes[] = new Scope($scope);
        }
        $event = new AuthorizationRequestResolveEvent(
            $authorization,
            $requestedScopes,
            new Client('Test client', $clientId, $secret),
            $this->createStub(UserInterface::class),
        );

        (new OAuthAuthorizationListener($requests, 'webapp'))($event);

        self::assertTrue($event->isPropagationStopped(), 'The listener must explicitly resolve the event.');
        self::assertSame($approved, $event->getAuthorizationResolution());
    }
}
