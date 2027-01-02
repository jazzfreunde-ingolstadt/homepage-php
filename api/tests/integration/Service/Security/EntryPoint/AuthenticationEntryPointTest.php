<?php

declare(strict_types=1);

namespace JazzfreundeTests\Api\Tests\Service\Security\EntryPoint;

use Jazzfreunde\Api\Service\Security\EntryPoint\AuthenticationEntryPoint;
use Jazzfreunde\Api\Service\Security\Request\SessionHelper;
use Jazzfreunde\UnitTest\UnitUnderTest;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tests for the authentication entry point.
 *
 * @internal
 *
 * @coversNothing
 */
final class AuthenticationEntryPointTest extends TestCase
{
    /**
     * Test the start method with a valid firewall name.
     */
    #[Test]
    #[TestWith(['main', 'security_link_login'])]
    #[TestWith(['low_trust', 'security_code_login'])]
    public function startWithValidFirewallName(
        string $firewallName,
        string $expectedRouteName
    ): void {
        $uut = new UnitUnderTest(AuthenticationEntryPoint::class);
        $uut->mock(UrlGeneratorInterface::class)
            ->expects($this->once())
            ->method('generate')
            ->with($this->equalTo($expectedRouteName))
            ->willReturn('http://example.com/'.$expectedRouteName);

        $uut->mock(Security::class)
            ->expects($this->once())
            ->method('getFirewallConfig')
            ->with($this->isInstanceOf(Request::class))
            ->willReturn(new FirewallConfig(
                name: $firewallName,
                userChecker: 'user_checker',
                securityEnabled: true,
                stateless: false,
                authenticators: [],
            ));

        $session = $this->createMock(Session::class);
        $session
            ->expects($this->once())
            ->method('set')
            ->with('redirect_uri', '');
        $request = new Request();
        $request->setSession($session);

        $response = $uut->target()
            ->start($request);

        $this->assertEquals('http://example.com/'.$expectedRouteName, $response->getTargetUrl());
    }

    /**
     * Test the start method with no firewall configuration.
     */
    #[Test]
    public function noFirewallConfigThrows(): void
    {
        $uut = new UnitUnderTest(AuthenticationEntryPoint::class);
        $uut->mock(Security::class)
            ->expects($this->once())
            ->method('getFirewallConfig')
            ->with($this->isInstanceOf(Request::class))
            ->willReturn(null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to load firewall for the request.');

        $request = new Request();
        $uut->target()->start($request);
    }

    /**
     * Test the start method with an unknown firewall name.
     */
    #[Test]
    public function unknownFirewallNameThrows(): void
    {
        $uut = new UnitUnderTest(AuthenticationEntryPoint::class);
        $uut->mock(Security::class)
            ->expects($this->once())
            ->method('getFirewallConfig')
            ->with($this->isInstanceOf(Request::class))
            ->willReturn(new FirewallConfig(
                name: 'unknown_firewall',
                userChecker: 'user_checker',
                securityEnabled: true,
                stateless: false,
                authenticators: [],
            ));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Unknown firewall name: 'unknown_firewall'");

        $request = new Request();
        $uut->target()->start($request);
    }

    /**
     * Test the retrieval of the redirect URI from the request.
     */
    #[Test]
    public function retrieveRedirectUri(): void
    {
        $uut = new UnitUnderTest(AuthenticationEntryPoint::class);
        $uut->mock(UrlGeneratorInterface::class)
            ->method('generate')
            ->willReturn('http://example.com/security_link_login');

        $uut->mock(Security::class)
            ->method('getFirewallConfig')
            ->willReturn(new FirewallConfig(
                name: 'main',
                userChecker: 'user_checker',
                securityEnabled: true,
                stateless: false,
                authenticators: [],
            ));

        $session = $this->createMock(Session::class);
        $session->expects($this->once())
            ->method('set')
            ->with('redirect_uri', 'http://example.com/referrer');
        $request = new Request();
        $request->headers->set('Referer', 'http://example.com/referrer');
        $request->setSession($session);

        $uut->target()
            ->start($request);
    }

    #[Test]
    #[TestWith(['guest', 'low_trust', 'https://example.com/oauth/authorize/guest?state=oauth-state'])]
    #[TestWith(['registered', 'main', '/existing-return-path'])]
    public function oauthReturnTargetIsIndependentOfReferrer(string $route, string $firewall, string $expectedUri): void
    {
        $uut = new UnitUnderTest(AuthenticationEntryPoint::class);
        $uut->mock(UrlGeneratorInterface::class)->method('generate')->willReturn('/login');
        $uut->mock(Security::class)->method('getFirewallConfig')->willReturn(new FirewallConfig(
            name: $firewall,
            userChecker: 'user_checker',
            securityEnabled: true,
            stateless: false,
            authenticators: [],
        ));

        $request = Request::create('https://example.com/oauth/authorize/'.$route.'?state=oauth-state');
        $request->attributes->set('_route', 'oauth2_authorize_'.$route);
        $request->headers->set('Referer', 'https://webapp.example.test/');
        $session = new Session(new MockArraySessionStorage());
        SessionHelper::setRedirectUri($session, '/existing-return-path');
        $request->setSession($session);

        $uut->target()->start($request);

        self::assertSame($expectedUri, SessionHelper::getRedirectUri($session));
    }
}
