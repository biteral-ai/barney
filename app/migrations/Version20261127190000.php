<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Items become jobs (the Jobs context): `items_item` becomes `jobs_job`, keeping every row, with
 * what a job now has: a title that may wait to be suggested (and whether the person gave it), the
 * time of its latest activity, its folder and when it was archived. Folders get their table. The
 * messages' and turns' `item_id` become `job_id`, and a turn says what it was for (`answer` for
 * every turn so far).
 *
 * SQLite cannot rename a column into a new table layout or add a NOT NULL column without a
 * default, so each table is rebuilt and its rows copied, as Doctrine itself does.
 */
final class Version20261127190000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Items become jobs, with folders and archiving; turns say what they were for';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE jobs_job (project_id CHAR(36) NOT NULL, title VARCHAR(200) DEFAULT NULL, title_by_person BOOLEAN NOT NULL, source VARCHAR(20) NOT NULL, phase VARCHAR(20) NOT NULL, turn VARCHAR(10) NOT NULL, opened_at DATETIME NOT NULL, waiting_since DATETIME NOT NULL, last_activity_at DATETIME NOT NULL, folder_id CHAR(36) DEFAULT NULL, archived_at DATETIME DEFAULT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO jobs_job (project_id, title, title_by_person, source, phase, turn, opened_at, waiting_since, last_activity_at, folder_id, archived_at, id) SELECT project_id, title, 1, source, phase, turn, opened_at, waiting_since, waiting_since, NULL, NULL, id FROM items_item');
		$this->addSql('DROP TABLE items_item');
		$this->addSql('CREATE INDEX jobs_job_list ON jobs_job (project_id, last_activity_at)');
		$this->addSql('CREATE TABLE jobs_folder (project_id CHAR(36) NOT NULL, name VARCHAR(80) NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE INDEX jobs_folder_project ON jobs_folder (project_id)');

		$this->addSql('CREATE TEMPORARY TABLE __temp__runs_turn AS SELECT project_id, project_key, item_id, provider, message, resumed_session_id, status, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id FROM runs_turn');
		$this->addSql('DROP TABLE runs_turn');
		$this->addSql('CREATE TABLE runs_turn (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, job_id VARCHAR(36) NOT NULL, provider VARCHAR(40) NOT NULL, message CLOB NOT NULL, resumed_session_id VARCHAR(64) DEFAULT NULL, status VARCHAR(10) NOT NULL, queued_at DATETIME NOT NULL, started_at DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, journal_cursor INTEGER NOT NULL, progress CLOB NOT NULL, reply CLOB DEFAULT NULL, next_session_id VARCHAR(64) DEFAULT NULL, tokens CLOB NOT NULL, total_tokens INTEGER NOT NULL, failure CLOB DEFAULT NULL, id CHAR(36) NOT NULL, purpose VARCHAR(10) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO runs_turn (project_id, project_key, job_id, provider, message, resumed_session_id, status, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id, purpose) SELECT project_id, project_key, item_id, provider, message, resumed_session_id, status, queued_at, started_at, ended_at, journal_cursor, progress, reply, next_session_id, tokens, total_tokens, failure, id, \'answer\' FROM __temp__runs_turn');
		$this->addSql('DROP TABLE __temp__runs_turn');
		$this->addSql('CREATE INDEX runs_turn_project ON runs_turn (project_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_job ON runs_turn (job_id, queued_at)');

		$this->addSql('CREATE TEMPORARY TABLE __temp__conversations_message AS SELECT project_id, item_id, author, author_name, body, turn_id, failure, created_at, id FROM conversations_message');
		$this->addSql('DROP TABLE conversations_message');
		$this->addSql('CREATE TABLE conversations_message (project_id CHAR(36) NOT NULL, job_id VARCHAR(36) NOT NULL, author VARCHAR(10) NOT NULL, author_name VARCHAR(200) NOT NULL, body CLOB NOT NULL, turn_id VARCHAR(36) DEFAULT NULL, failure BOOLEAN NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO conversations_message (project_id, job_id, author, author_name, body, turn_id, failure, created_at, id) SELECT project_id, item_id, author, author_name, body, turn_id, failure, created_at, id FROM __temp__conversations_message');
		$this->addSql('DROP TABLE __temp__conversations_message');
		$this->addSql('CREATE INDEX conversations_message_job ON conversations_message (project_id, job_id, created_at)');

		// A job's latest activity is its latest message, when it has any.
		$this->addSql('UPDATE jobs_job SET last_activity_at = (SELECT MAX(created_at) FROM conversations_message WHERE conversations_message.job_id = jobs_job.id) WHERE EXISTS (SELECT 1 FROM conversations_message WHERE conversations_message.job_id = jobs_job.id)');
	}

	public function down(Schema $schema): void
	{
		$this->throwIrreversibleMigrationException('Jobs are not turned back into items.');
	}
}
