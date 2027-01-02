<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use LogicException;
use Symfony\Component\Uid\Uuid;

use function is_string;

/**
 * Reads and creates guest subjects keyed by normalized, verified email.
 */
final readonly class OidcGuestIdentityRepository
{
    public function __construct(private Connection $connection) {}

    /**
     * Finds the existing guest UUID without creating an identity.
     *
     * @return null|string The persisted subject, or null when the email has no guest identity
     *
     * @throws LogicException If the stored subject is not a UUID
     */
    public function findSubjectForEmail(string $email): ?string
    {
        $subject = $this->connection->fetchOne('SELECT subject FROM oidc_guest_identities WHERE email = ?', [$email]);

        if (false === $subject) {
            return null;
        }
        if (!is_string($subject) || !Uuid::isValid($subject)) {
            throw new LogicException('Stored OIDC guest subject is not a UUID.');
        }

        return $subject;
    }

    /**
     * Persists a guest UUID or returns the UUID saved by a concurrent request for the same email.
     *
     * @throws UniqueConstraintViolationException If the insert conflicts and no identity exists for the email
     */
    public function createSubjectForEmail(string $email): string
    {
        $subject = Uuid::v4()->toRfc4122();

        try {
            $this->connection->insert('oidc_guest_identities', ['subject' => $subject, 'email' => $email]);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->findSubjectForEmail($email) ?? throw $exception;
        }

        return $subject;
    }
}
