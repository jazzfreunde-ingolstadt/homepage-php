<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Event\Listener\Security;

use Doctrine\ORM\EntityManagerInterface;
use Jazzfreunde\Api\Entity\Security\User;
use Jazzfreunde\Api\Event\Listener\Security\OAuthAuthorizationListener;
use Jazzfreunde\Api\Service\Security\OAuth\OAuthAccountIdentity;
use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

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
    #[TestWith(['webapp', null, 'S256', ['registered'], 'oauth2_authorize_registered', true, true], 'registered account approved')]
    #[TestWith(['webapp', null, 'S256', ['registered'], 'oauth2_authorize_registered', false], 'registered scope denied without an account')]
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
        bool $registeredAccount = false,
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
        $user = $this->createStub(UserInterface::class);
        if ($registeredAccount) {
            $user = $this->createStub(User::class);
            $user->uuid = Uuid::v4();
        }
        $event = new AuthorizationRequestResolveEvent(
            $authorization,
            $requestedScopes,
            new Client('Test client', $clientId, $secret),
            $user,
        );

        (new OAuthAuthorizationListener($requests, new OAuthAccountIdentity($this->createStub(EntityManagerInterface::class))))($event);

        self::assertTrue($event->isPropagationStopped(), 'The listener must explicitly resolve the event.');
        self::assertSame($approved, $event->getAuthorizationResolution());
    }
}
