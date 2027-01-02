<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MariaDB1060Platform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates persistent guest subjects and code context that expires with League's authorization codes.
 */
final class Version20261228213000 extends AbstractMigration
{
    /**
     * {@inheritDoc}
     */
    public function getDescription(): string
    {
        return 'Store guest subjects and OIDC authorization code context';
    }

    /**
     * {@inheritDoc}
     */
    public function isTransactional(): bool
    {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof MariaDB1060Platform, 'Migration can only be executed safely on \'mariadb 10.6\' and higher.');

        $this->addSql('CREATE TABLE oidc_guest_identities (subject VARCHAR(36) NOT NULL, email VARCHAR(254) NOT NULL, UNIQUE INDEX UNIQ_912645F9E7927C74 (email), PRIMARY KEY (subject)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE oidc_authorizations (subject VARCHAR(36) NOT NULL, nonce LONGTEXT DEFAULT NULL, roles JSON NOT NULL, code_id CHAR(80) NOT NULL, registered_email VARCHAR(254) DEFAULT NULL, PRIMARY KEY (code_id), CONSTRAINT FK_DDDC5F9527DAFE17 FOREIGN KEY (code_id) REFERENCES oauth2_authorization_code (identifier) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    /**
     * {@inheritDoc}
     */
    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof MariaDB1060Platform, 'Migration can only be executed safely on \'mariadb 10.6\' and higher.');

        $this->addSql('DROP TABLE oidc_authorizations');
        $this->addSql('DROP TABLE oidc_guest_identities');
    }
}
