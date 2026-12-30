<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Event;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use League\Bundle\OAuth2ServerBundle\Model\AccessToken;
use League\Bundle\OAuth2ServerBundle\Model\AuthorizationCode;

use function in_array;

/**
 * Allows OAuth records to store the full email length supported by the application.
 */
#[AsDoctrineListener(event: Events::loadClassMetadata)]
final class OAuthUserIdentifierMappingListener
{
    /**
     * Expand the bundle's user identifier columns to match application email addresses.
     */
    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        if (in_array($metadata->getName(), [AccessToken::class, AuthorizationCode::class], true)) {
            $metadata->getFieldMapping('userIdentifier')->length = 254;
        }
    }
}
