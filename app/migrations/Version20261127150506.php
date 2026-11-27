<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Access: the people who may sign in. Nothing in this table can be signed in with by itself: the
 * password is a hash, the authenticator secret is encrypted, the invitation and the recovery codes
 * are keyed fingerprints.
 */
final class Version20261127150506 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'People who may sign in';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE access_person (email VARCHAR(180) NOT NULL, name VARCHAR(200) NOT NULL, password_hash VARCHAR(255) DEFAULT NULL, authenticator_secret VARCHAR(255) DEFAULT NULL, recovery_code_fingerprints CLOB NOT NULL, invitation_fingerprint VARCHAR(64) DEFAULT NULL, invitation_expires_at DATETIME DEFAULT NULL, setup_completed_at DATETIME DEFAULT NULL, credentials_version INTEGER NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_C6574444E7927C74 ON access_person (email)');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_C6574444F4FC794A ON access_person (invitation_fingerprint)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE access_person');
	}
}
