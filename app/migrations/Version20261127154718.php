<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Environments: the AI provider whose program an environment's image carries.
 */
final class Version20261127154718 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Environment provider';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN provider_key VARCHAR(40) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__environments_environment AS SELECT project_id, project_key, host_id, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, id FROM environments_environment');
		$this->addSql('DROP TABLE environments_environment');
		$this->addSql('CREATE TABLE environments_environment (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, host_id VARCHAR(36) NOT NULL, repository VARCHAR(255) NOT NULL, packages CLOB NOT NULL, ulimits CLOB NOT NULL, setup_command CLOB DEFAULT NULL, start_command CLOB DEFAULT NULL, stage VARCHAR(20) NOT NULL, deploy_key VARCHAR(255) DEFAULT NULL, last_failure CLOB DEFAULT NULL, last_failure_at DATETIME DEFAULT NULL, configured_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO environments_environment (project_id, project_key, host_id, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, id) SELECT project_id, project_key, host_id, repository, packages, ulimits, setup_command, start_command, stage, deploy_key, last_failure, last_failure_at, configured_at, id FROM __temp__environments_environment');
		$this->addSql('DROP TABLE __temp__environments_environment');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_F026D644166D1F9C ON environments_environment (project_id)');
	}
}
