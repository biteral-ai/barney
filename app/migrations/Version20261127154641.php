<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Providers: the AI providers, their pinned program version and their credential (encrypted).
 */
final class Version20261127154641 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'AI providers';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE providers_provider (provider_key VARCHAR(40) NOT NULL, kind VARCHAR(20) NOT NULL, version VARCHAR(20) NOT NULL, release_checksum VARCHAR(64) NOT NULL, model VARCHAR(64) DEFAULT NULL, credential_kind VARCHAR(20) DEFAULT NULL, encrypted_credential CLOB DEFAULT NULL, weekly_utilization DOUBLE PRECISION DEFAULT NULL, weekly_resets_at DATETIME DEFAULT NULL, session_utilization DOUBLE PRECISION DEFAULT NULL, session_resets_at DATETIME DEFAULT NULL, limits_reported_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_30FBCD10D74DDA64 ON providers_provider (provider_key)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE providers_provider');
	}
}
