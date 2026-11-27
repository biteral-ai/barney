<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Hosts: the work hosts Lenny drives over SSH. The private key is stored encrypted.
 */
final class Version20261127152620 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Work hosts';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE hosts_host (host_key VARCHAR(40) NOT NULL, name VARCHAR(100) NOT NULL, address VARCHAR(255) NOT NULL, port INTEGER NOT NULL, unix_user VARCHAR(32) NOT NULL, encrypted_private_key CLOB NOT NULL, public_key VARCHAR(255) NOT NULL, pinned_host_key CLOB DEFAULT NULL, pinned_fingerprint VARCHAR(60) DEFAULT NULL, last_check_at DATETIME DEFAULT NULL, last_check_ok BOOLEAN DEFAULT NULL, last_check_report CLOB DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_410EEB587C890C44 ON hosts_host (host_key)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE hosts_host');
	}
}
