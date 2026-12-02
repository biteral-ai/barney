<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201151353 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Runs: when a turn\'s end was told to whoever waited for it';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE runs_turn ADD COLUMN announced_at DATETIME DEFAULT NULL');
		// The turns ended before this were told in their time.
		$this->addSql('UPDATE runs_turn SET announced_at = ended_at WHERE ended_at IS NOT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__runs_turn AS SELECT project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, model, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id FROM runs_turn');
		$this->addSql('DROP TABLE runs_turn');
		$this->addSql('CREATE TABLE runs_turn (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, job_id VARCHAR(36) DEFAULT NULL, provider VARCHAR(40) NOT NULL, message CLOB NOT NULL, resumed_session_id VARCHAR(64) DEFAULT NULL, status VARCHAR(10) NOT NULL, effort VARCHAR(10) DEFAULT NULL, model VARCHAR(64) DEFAULT NULL, purpose VARCHAR(10) NOT NULL, queued_at DATETIME NOT NULL, started_at DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, journal_cursor INTEGER NOT NULL, progress CLOB NOT NULL, reply CLOB DEFAULT NULL, next_session_id VARCHAR(64) DEFAULT NULL, tokens CLOB NOT NULL, total_tokens INTEGER NOT NULL, failure CLOB DEFAULT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO runs_turn (project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, model, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id) SELECT project_id, project_key, job_id, provider, message, resumed_session_id, status, effort, model, purpose, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id FROM __temp__runs_turn');
		$this->addSql('DROP TABLE __temp__runs_turn');
		$this->addSql('CREATE INDEX runs_turn_job ON runs_turn (job_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_project ON runs_turn (project_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_provider ON runs_turn (provider, purpose, queued_at)');
	}
}
