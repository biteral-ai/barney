<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The provider wizard: a provider's name (several can drive the same program, one per account;
 * one added before is named after its key), an environment's container marked to rebuild after a
 * switch of provider (the stage it reached is kept), and check turns, which belong to no job.
 */
final class Version20261129103101 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Provider names, environments to rebuild, check turns';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN rebuild_needed BOOLEAN DEFAULT 0 NOT NULL');
		$this->addSql('ALTER TABLE providers_provider ADD COLUMN name VARCHAR(60) DEFAULT \'\' NOT NULL');
		$this->addSql('UPDATE providers_provider SET name = provider_key');
		$this->addSql('CREATE TEMPORARY TABLE __temp__runs_turn AS SELECT project_id, project_key, job_id, provider, message, resumed_session_id, status, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id, purpose, effort FROM runs_turn');
		$this->addSql('DROP TABLE runs_turn');
		$this->addSql('CREATE TABLE runs_turn (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, job_id VARCHAR(36) DEFAULT NULL, provider VARCHAR(40) NOT NULL, message CLOB NOT NULL, resumed_session_id VARCHAR(64) DEFAULT NULL, status VARCHAR(10) NOT NULL, queued_at DATETIME NOT NULL, started_at DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, journal_cursor INTEGER NOT NULL, progress CLOB NOT NULL, reply CLOB DEFAULT NULL, next_session_id VARCHAR(64) DEFAULT NULL, tokens CLOB NOT NULL, total_tokens INTEGER NOT NULL, failure CLOB DEFAULT NULL, id CHAR(36) NOT NULL, purpose VARCHAR(10) NOT NULL, effort VARCHAR(10) DEFAULT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO runs_turn (project_id, project_key, job_id, provider, message, resumed_session_id, status, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id, purpose, effort) SELECT project_id, project_key, job_id, provider, message, resumed_session_id, status, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id, purpose, effort FROM __temp__runs_turn');
		$this->addSql('DROP TABLE __temp__runs_turn');
		$this->addSql('CREATE INDEX runs_turn_job ON runs_turn (job_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_project ON runs_turn (project_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_provider ON runs_turn (provider, purpose, queued_at)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__environments_environment AS SELECT project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id FROM environments_environment');
		$this->addSql('DROP TABLE environments_environment');
		$this->addSql('CREATE TABLE environments_environment (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, host_id VARCHAR(36) NOT NULL, provider_key VARCHAR(40) DEFAULT NULL, repository VARCHAR(255) NOT NULL, packages CLOB NOT NULL, ulimits CLOB NOT NULL, setup_command CLOB DEFAULT NULL, start_command CLOB DEFAULT NULL, stage VARCHAR(20) NOT NULL, deploy_key VARCHAR(255) DEFAULT NULL, last_failure CLOB DEFAULT NULL, last_failure_at DATETIME DEFAULT NULL, configured_at DATETIME NOT NULL, activity VARCHAR(20) DEFAULT NULL, activity_started_at DATETIME DEFAULT NULL, activity_heard_at DATETIME DEFAULT NULL, activity_log CLOB DEFAULT \'\' NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO environments_environment (project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id) SELECT project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id FROM __temp__environments_environment');
		$this->addSql('DROP TABLE __temp__environments_environment');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_F026D644166D1F9C ON environments_environment (project_id)');
		$this->addSql('CREATE TEMPORARY TABLE __temp__providers_provider AS SELECT provider_key, kind, version, release_checksum, model, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id FROM providers_provider');
		$this->addSql('DROP TABLE providers_provider');
		$this->addSql('CREATE TABLE providers_provider (provider_key VARCHAR(40) NOT NULL, kind VARCHAR(20) NOT NULL, version VARCHAR(20) NOT NULL, release_checksum VARCHAR(64) NOT NULL, model VARCHAR(64) DEFAULT NULL, credential_kind VARCHAR(20) DEFAULT NULL, encrypted_credential CLOB DEFAULT NULL, weekly_utilization DOUBLE PRECISION DEFAULT NULL, weekly_resets_at DATETIME DEFAULT NULL, session_utilization DOUBLE PRECISION DEFAULT NULL, session_resets_at DATETIME DEFAULT NULL, limits_reported_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO providers_provider (provider_key, kind, version, release_checksum, model, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id) SELECT provider_key, kind, version, release_checksum, model, credential_kind, encrypted_credential, weekly_utilization, weekly_resets_at, session_utilization, session_resets_at, limits_reported_at, created_at, id FROM __temp__providers_provider');
		$this->addSql('DROP TABLE __temp__providers_provider');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_30FBCD10D74DDA64 ON providers_provider (provider_key)');
		$this->addSql('CREATE TEMPORARY TABLE __temp__runs_turn AS SELECT project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id FROM runs_turn');
		$this->addSql('DROP TABLE runs_turn');
		$this->addSql('CREATE TABLE runs_turn (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, job_id VARCHAR(36) NOT NULL, provider VARCHAR(40) NOT NULL, message CLOB NOT NULL, resumed_session_id VARCHAR(64) DEFAULT NULL, status VARCHAR(10) NOT NULL, effort VARCHAR(10) DEFAULT NULL, purpose VARCHAR(10) NOT NULL, queued_at DATETIME NOT NULL, started_at DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, journal_cursor INTEGER NOT NULL, progress CLOB NOT NULL, reply CLOB DEFAULT NULL, next_session_id VARCHAR(64) DEFAULT NULL, tokens CLOB NOT NULL, total_tokens INTEGER NOT NULL, failure CLOB DEFAULT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO runs_turn (project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id) SELECT project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id FROM __temp__runs_turn');
		$this->addSql('DROP TABLE __temp__runs_turn');
		$this->addSql('CREATE INDEX runs_turn_job ON runs_turn (job_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_project ON runs_turn (project_id, queued_at)');
	}
}
