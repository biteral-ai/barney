<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The worker's queue (messenger_messages) and an environment's running step with its output.
 */
final class Version20261127160327 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Background work and environment activity';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE messenger_messages (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, body CLOB NOT NULL, headers CLOB NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL)');
		$this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages (queue_name, available_at, delivered_at, id)');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN activity VARCHAR(20) DEFAULT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN activity_started_at DATETIME DEFAULT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN activity_heard_at DATETIME DEFAULT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN activity_log CLOB DEFAULT \'\' NOT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE messenger_messages');
		$this->addSql('CREATE TEMPORARY TABLE __temp__environments_environment AS SELECT project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, id FROM environments_environment');
		$this->addSql('DROP TABLE environments_environment');
		$this->addSql('CREATE TABLE environments_environment (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, host_id VARCHAR(36) NOT NULL, provider_key VARCHAR(40) DEFAULT NULL, repository VARCHAR(255) NOT NULL, packages CLOB NOT NULL, ulimits CLOB NOT NULL, setup_command CLOB DEFAULT NULL, start_command CLOB DEFAULT NULL, stage VARCHAR(20) NOT NULL, deploy_key VARCHAR(255) DEFAULT NULL, last_failure CLOB DEFAULT NULL, last_failure_at DATETIME DEFAULT NULL, configured_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO environments_environment (project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, id) SELECT project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, id FROM __temp__environments_environment');
		$this->addSql('DROP TABLE __temp__environments_environment');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_F026D644166D1F9C ON environments_environment (project_id)');
	}
}
