<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * What a provider's turns cost: this month's and today's spending (UTC, US dollars, as each turn's
 * program reckoned it), and since when it is counted.
 */
final class Version20261130095612 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Providers\' spending this month and today';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN spent_month VARCHAR(7) DEFAULT NULL');
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN month_spent DOUBLE PRECISION DEFAULT 0 NOT NULL');
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN spent_day VARCHAR(10) DEFAULT NULL');
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN day_spent DOUBLE PRECISION DEFAULT 0 NOT NULL');
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN spending_since DATETIME DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__providers_provider AS SELECT provider_key, name, kind, version, release_checksum, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id FROM providers_provider');
		$this->addSql('DROP TABLE providers_provider');
		$this->addSql('CREATE TABLE providers_provider (provider_key VARCHAR(40) NOT NULL, name VARCHAR(60) DEFAULT \'\' NOT NULL, kind VARCHAR(20) NOT NULL, version VARCHAR(20) NOT NULL, release_checksum VARCHAR(64) NOT NULL, credential_kind VARCHAR(20) DEFAULT NULL, encrypted_credential CLOB DEFAULT NULL, weekly_utilization DOUBLE PRECISION DEFAULT NULL, weekly_resets_at DATETIME DEFAULT NULL, session_utilization DOUBLE PRECISION DEFAULT NULL, session_resets_at DATETIME DEFAULT NULL, limits_reported_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO providers_provider (provider_key, name, kind, version, release_checksum, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id) SELECT provider_key, name, kind, version, release_checksum, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id FROM __temp__providers_provider');
		$this->addSql('DROP TABLE __temp__providers_provider');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_30FBCD10D74DDA64 ON providers_provider (provider_key)');
	}
}
