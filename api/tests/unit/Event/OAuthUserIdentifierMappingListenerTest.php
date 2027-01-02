<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Tests\Event;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Jazzfreunde\Api\Event\OAuthUserIdentifierMappingListener;
use League\Bundle\OAuth2ServerBundle\Model\AccessToken;
use League\Bundle\OAuth2ServerBundle\Model\AuthorizationCode;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
final class OAuthUserIdentifierMappingListenerTest extends TestCase
{
    /** @param class-string $entity */
    #[TestWith([AccessToken::class, 'userIdentifier', 254])]
    #[TestWith([AuthorizationCode::class, 'userIdentifier', 254])]
    #[TestWith([Client::class, 'name', 128])]
    public function testOnlyWidensOAuthUserIdentifiers(string $entity, string $field, int $expectedLength): void
    {
        $metadata = new ClassMetadata($entity);
        $metadata->mapField(['fieldName' => $field, 'type' => 'string', 'length' => 128]);

        (new OAuthUserIdentifierMappingListener())->loadClassMetadata(
            new LoadClassMetadataEventArgs($metadata, $this->createStub(EntityManagerInterface::class)),
        );

        self::assertSame($expectedLength, $metadata->getFieldMapping($field)->length);
    }
}
