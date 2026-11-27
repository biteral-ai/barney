<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Runs and Conversations: every turn of the agents (the ledger) and the messages of each item.
 */
final class Version20261127165359 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Turns and conversations';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE conversations_message (project_id CHAR(36) NOT NULL, item_id VARCHAR(36) NOT NULL, author VARCHAR(10) NOT NULL, author_name VARCHAR(200) NOT NULL, body CLOB NOT NULL, turn_id VARCHAR(36) DEFAULT NULL, failure BOOLEAN NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE INDEX conversations_message_item ON conversations_message (project_id, item_id, created_at)');
		$this->addSql('CREATE TABLE runs_turn (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, item_id VARCHAR(36) NOT NULL, provider VARCHAR(40) NOT NULL, message CLOB NOT NULL, resumed_session_id VARCHAR(64) DEFAULT NULL, status VARCHAR(10) NOT NULL, queued_at DATETIME NOT NULL, started_at DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, journal_cursor INTEGER NOT NULL, progress CLOB NOT NULL, reply CLOB DEFAULT NULL, next_session_id VARCHAR(64) DEFAULT NULL, tokens CLOB NOT NULL, total_tokens INTEGER NOT NULL, failure CLOB DEFAULT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE INDEX runs_turn_item ON runs_turn (item_id, queued_at)');
		$this->addSql('CREATE INDEX runs_turn_project ON runs_turn (project_id, queued_at)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE conversations_message');
		$this->addSql('DROP TABLE runs_turn');
	}
}
