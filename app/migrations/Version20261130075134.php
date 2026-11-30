<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The model is chosen per message: a provider no longer stores one (its program has a default),
 * and each turn records the model it runs on (null for the program's default).
 */
final class Version20261130075134 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Models chosen per turn, not per provider';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__providers_provider AS SELECT provider_key, kind, version, release_checksum, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id, name FROM providers_provider');
		$this->addSql('DROP TABLE providers_provider');
		$this->addSql('CREATE TABLE providers_provider (provider_key VARCHAR(40) NOT NULL, kind VARCHAR(20) NOT NULL, version VARCHAR(20) NOT NULL, release_checksum VARCHAR(64) NOT NULL, credential_kind VARCHAR(20) DEFAULT NULL, encrypted_credential CLOB DEFAULT NULL, weekly_utilization DOUBLE PRECISION DEFAULT NULL, weekly_resets_at DATETIME DEFAULT NULL, session_utilization DOUBLE PRECISION DEFAULT NULL, session_resets_at DATETIME DEFAULT NULL, limits_reported_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, name VARCHAR(60) DEFAULT \'\' NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO providers_provider (provider_key, kind, version, release_checksum, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id, name) SELECT provider_key, kind, version, release_checksum, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id, name FROM __temp__providers_provider');
		$this->addSql('DROP TABLE __temp__providers_provider');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_30FBCD10D74DDA64 ON providers_provider (provider_key)');
		$this->addSql('ALTER TABLE runs_turn ADD COLUMN model VARCHAR(64) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN model VARCHAR(64) DEFAULT NULL');
		$this->addSql('CREATE TEMPORARY TABLE __temp__runs_turn AS SELECT project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id FROM runs_turn');
		$this->addSql('DROP TABLE runs_turn');
		$this->addSql('CREATE TABLE runs_turn (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, job_id VARCHAR(36) DEFAULT NULL, provider VARCHAR(40) NOT NULL, message CLOB NOT NULL, resumed_session_id VARCHAR(64) DEFAULT NULL, status VARCHAR(10) NOT NULL, effort VARCHAR(10) DEFAULT NULL, purpose VARCHAR(10) NOT NULL, queued_at DATETIME NOT NULL, started_at DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, journal_cursor INTEGER NOT NULL, progress CLOB NOT NULL, reply CLOB DEFAULT NULL, next_session_id VARCHAR(64) DEFAULT NULL, tokens CLOB NOT NULL, total_tokens INTEGER NOT NULL, failure CLOB DEFAULT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO runs_turn (project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id) SELECT project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id FROM __temp__runs_turn');
		$this->addSql('DROP TABLE __temp__runs_turn');
		$this->addSql('CREATE INDEX runs_turn_job ON runs_turn (job_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_project ON runs_turn (project_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_provider ON runs_turn (provider, purpose, queued_at)');
	}
}
