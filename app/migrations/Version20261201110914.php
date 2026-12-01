<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Where a project's repository is kept (GitHub for every existing one) and the key of a server of
 * the owner's own (docs/decisions/2026-12-01-repository-hostings.md); a longer SSH address.
 */
final class Version20261201110914 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Environments: repository hosting, the server\'s key, longer repository addresses';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__environments_environment AS SELECT project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id, stop_command, commands_from, services, setups FROM environments_environment');
		$this->addSql('DROP TABLE environments_environment');
		$this->addSql('CREATE TABLE environments_environment (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, host_id VARCHAR(36) NOT NULL, provider_key VARCHAR(40) DEFAULT NULL, repository VARCHAR(600) NOT NULL, packages CLOB NOT NULL, ulimits CLOB NOT NULL, setup_command CLOB DEFAULT NULL, start_command CLOB DEFAULT NULL, stage VARCHAR(20) NOT NULL, rebuild_needed BOOLEAN DEFAULT 0 NOT NULL, deploy_key VARCHAR(255) DEFAULT NULL, last_failure CLOB DEFAULT NULL, last_failure_at DATETIME DEFAULT NULL, configured_at DATETIME NOT NULL, activity VARCHAR(20) DEFAULT NULL, activity_started_at DATETIME DEFAULT NULL, activity_heard_at DATETIME DEFAULT NULL, activity_log CLOB DEFAULT \'\' NOT NULL, id CHAR(36) NOT NULL, stop_command CLOB DEFAULT NULL, commands_from VARCHAR(20) DEFAULT NULL, services CLOB DEFAULT \'[]\' NOT NULL, setups CLOB DEFAULT \'[]\' NOT NULL, repository_hosting VARCHAR(20) DEFAULT \'github\' NOT NULL, host_key CLOB DEFAULT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO environments_environment (project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id, stop_command, commands_from, services, setups) SELECT project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id, stop_command, commands_from, services, setups FROM __temp__environments_environment');
		$this->addSql('DROP TABLE __temp__environments_environment');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_F026D644166D1F9C ON environments_environment (project_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__environments_environment AS SELECT project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stop_command, commands_from, services, setups, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id FROM environments_environment');
		$this->addSql('DROP TABLE environments_environment');
		$this->addSql('CREATE TABLE environments_environment (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, host_id VARCHAR(36) NOT NULL, provider_key VARCHAR(40) DEFAULT NULL, repository VARCHAR(255) NOT NULL, packages CLOB NOT NULL, ulimits CLOB NOT NULL, setup_command CLOB DEFAULT NULL, start_command CLOB DEFAULT NULL, stop_command CLOB DEFAULT NULL, commands_from VARCHAR(20) DEFAULT NULL, services CLOB DEFAULT \'[]\' NOT NULL, setups CLOB DEFAULT \'[]\' NOT NULL, stage VARCHAR(20) NOT NULL, rebuild_needed BOOLEAN DEFAULT 0 NOT NULL, deploy_key VARCHAR(255) DEFAULT NULL, last_failure CLOB DEFAULT NULL, last_failure_at DATETIME DEFAULT NULL, configured_at DATETIME NOT NULL, activity VARCHAR(20) DEFAULT NULL, activity_started_at DATETIME DEFAULT NULL, activity_heard_at DATETIME DEFAULT NULL, activity_log CLOB DEFAULT \'\' NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO environments_environment (project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stop_command, commands_from, services, setups, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id) SELECT project_id, project_key, host_id, provider_key, repository, packages, ulimits, setup_command, start_command, stop_command, commands_from, services, setups, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id FROM __temp__environments_environment');
		$this->addSql('DROP TABLE __temp__environments_environment');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_F026D644166D1F9C ON environments_environment (project_id)');
	}
}
