<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * When a host's check was queued, until it ends: the check runs in the quick worker, the page
 * follows it.
 */
final class Version20261130192534 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'A host\'s check under way';
	}

	public function up(Schema $schema): void
	{
		// this up() migration is auto-generated, please modify it to your needs
		$this->addSql('ALTER TABLE hosts_host ADD COLUMN checking_since DATETIME DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		// this down() migration is auto-generated, please modify it to your needs
		$this->addSql('CREATE TEMPORARY TABLE __temp__hosts_host AS SELECT host_key, name, address, port, unix_user, encrypted_private_key, public_key, pinned_host_key, pinned_fingerprint, last_check_at, last_check_ok, last_check_report, image, created_at, id FROM hosts_host');
		$this->addSql('DROP TABLE hosts_host');
		$this->addSql('CREATE TABLE hosts_host (host_key VARCHAR(40) NOT NULL, name VARCHAR(100) NOT NULL, address VARCHAR(255) NOT NULL, port INTEGER NOT NULL, unix_user VARCHAR(32) NOT NULL, encrypted_private_key CLOB NOT NULL, public_key VARCHAR(255) NOT NULL, pinned_host_key CLOB DEFAULT NULL, pinned_fingerprint VARCHAR(60) DEFAULT NULL, last_check_at DATETIME DEFAULT NULL, last_check_ok BOOLEAN DEFAULT NULL, last_check_report CLOB DEFAULT NULL, image VARCHAR(120) DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO hosts_host (host_key, name, address, port, unix_user, encrypted_private_key, public_key, pinned_host_key, pinned_fingerprint, last_check_at, last_check_ok, last_check_report, image, created_at, id) SELECT host_key, name, address, port, unix_user, encrypted_private_key, public_key, pinned_host_key, pinned_fingerprint, last_check_at, last_check_ok, last_check_report, image, created_at, id FROM __temp__hosts_host');
		$this->addSql('DROP TABLE __temp__hosts_host');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_410EEB587C890C44 ON hosts_host (host_key)');
	}
}
