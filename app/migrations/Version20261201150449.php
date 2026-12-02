<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201150449 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Environments: steps with an id, asked for then taken, that can be stopped; a failure with its step and its causes; what the look foresees; an image out of date';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN last_failure_step VARCHAR(20) DEFAULT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN last_problems CLOB DEFAULT \'[]\' NOT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN foreseen CLOB DEFAULT \'[]\' NOT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN image_outdated BOOLEAN DEFAULT 0 NOT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN activity_id VARCHAR(64) DEFAULT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN activity_asked_at DATETIME DEFAULT NULL');
		$this->addSql('ALTER TABLE environments_environment ADD COLUMN stop_asked BOOLEAN DEFAULT 0 NOT NULL');
		// A container waiting for a rebuild may lack its provider's program: the next turn rebuilds it.
		$this->addSql('UPDATE environments_environment SET image_outdated = rebuild_needed');
		// A step under way has no id, so nothing could report on it or end it: it is freed.
		$this->addSql('UPDATE environments_environment SET activity = NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__environments_environment AS SELECT project_id, project_key, host_id, provider_key, repository, repository_hosting, host_key, packages, ulimits, setup_command, start_command, stop_command, commands_from, services, setups, private_files, needed_files, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id FROM environments_environment');
		$this->addSql('DROP TABLE environments_environment');
		$this->addSql('CREATE TABLE environments_environment (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, host_id VARCHAR(36) NOT NULL, provider_key VARCHAR(40) DEFAULT NULL, repository VARCHAR(600) NOT NULL, repository_hosting VARCHAR(20) DEFAULT \'github\' NOT NULL, host_key CLOB DEFAULT NULL, packages CLOB NOT NULL, ulimits CLOB NOT NULL, setup_command CLOB DEFAULT NULL, start_command CLOB DEFAULT NULL, stop_command CLOB DEFAULT NULL, commands_from VARCHAR(20) DEFAULT NULL, services CLOB DEFAULT \'[]\' NOT NULL, setups CLOB DEFAULT \'[]\' NOT NULL, private_files CLOB DEFAULT \'[]\' NOT NULL, needed_files CLOB DEFAULT \'[]\' NOT NULL, stage VARCHAR(20) NOT NULL, rebuild_needed BOOLEAN DEFAULT 0 NOT NULL, deploy_key VARCHAR(255) DEFAULT NULL, last_failure CLOB DEFAULT NULL, last_failure_at DATETIME DEFAULT NULL, configured_at DATETIME NOT NULL, activity VARCHAR(20) DEFAULT NULL, activity_started_at DATETIME DEFAULT NULL, activity_heard_at DATETIME DEFAULT NULL, activity_log CLOB DEFAULT \'\' NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO environments_environment (project_id, project_key, host_id, provider_key, repository, repository_hosting, host_key, packages, ulimits, setup_command, start_command, stop_command, commands_from, services, setups, private_files, needed_files, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id) SELECT project_id, project_key, host_id, provider_key, repository, repository_hosting, host_key, packages, ulimits, setup_command, start_command, stop_command, commands_from, services, setups, private_files, needed_files, stage, rebuild_needed, deploy_key, last_failure, last_failure_at, configured_at, activity, activity_started_at, activity_heard_at, activity_log, id FROM __temp__environments_environment');
		$this->addSql('DROP TABLE __temp__environments_environment');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_F026D644166D1F9C ON environments_environment (project_id)');
	}
}
