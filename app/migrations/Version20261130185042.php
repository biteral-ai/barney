<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A provider's credential: its last four characters, the provider's words when it refused it, and
 * why it refused the last turn otherwise (docs/decisions/2026-11-30-removing-and-credentials.md).
 */
final class Version20261130185042 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'A provider\'s credential hint and refusal reasons';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN credential_hint VARCHAR(4) DEFAULT NULL');
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN credential_problem VARCHAR(400) DEFAULT NULL');
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN rejection VARCHAR(400) DEFAULT NULL');
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN rejected_at DATETIME DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__providers_provider AS SELECT provider_key, name, kind, version, release_checksum, credential_kind, encrypted_credential, credential_refused_at, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, spent_month, month_spent, spent_day, day_spent, spending_since, models, models_listed_at, checking_since, check_problem, created_at, id FROM providers_provider');
		$this->addSql('DROP TABLE providers_provider');
		$this->addSql('CREATE TABLE providers_provider (provider_key VARCHAR(40) NOT NULL, name VARCHAR(60) DEFAULT \'\' NOT NULL, kind VARCHAR(20) NOT NULL, version VARCHAR(20) NOT NULL, release_checksum VARCHAR(64) NOT NULL, credential_kind VARCHAR(20) DEFAULT NULL, encrypted_credential CLOB DEFAULT NULL, credential_refused_at DATETIME DEFAULT NULL, weekly_utilization DOUBLE PRECISION DEFAULT NULL, weekly_resets_at DATETIME DEFAULT NULL, session_utilization DOUBLE PRECISION DEFAULT NULL, session_resets_at DATETIME DEFAULT NULL, limits_reported_at DATETIME DEFAULT NULL, spent_month VARCHAR(7) DEFAULT NULL, month_spent DOUBLE PRECISION DEFAULT 0 NOT NULL, spent_day VARCHAR(10) DEFAULT NULL, day_spent DOUBLE PRECISION DEFAULT 0 NOT NULL, spending_since DATETIME DEFAULT NULL, models CLOB DEFAULT NULL, models_listed_at DATETIME DEFAULT NULL, checking_since DATETIME DEFAULT NULL, check_problem VARCHAR(400) DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO providers_provider (provider_key, name, kind, version, release_checksum, credential_kind, encrypted_credential, credential_refused_at, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, spent_month, month_spent, spent_day, day_spent, spending_since, models, models_listed_at, checking_since, check_problem, created_at, id) SELECT provider_key, name, kind, version, release_checksum, credential_kind, encrypted_credential, credential_refused_at, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, spent_month, month_spent, spent_day, day_spent, spending_since, models, models_listed_at, checking_since, check_problem, created_at, id FROM __temp__providers_provider');
		$this->addSql('DROP TABLE __temp__providers_provider');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_30FBCD10D74DDA64 ON providers_provider (provider_key)');
	}
}
