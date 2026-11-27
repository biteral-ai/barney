<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Environments: each project's container on a work host, one per project.
 */
final class Version20261127152951 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Project environments';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE environments_environment (project_id CHAR(36) NOT NULL, project_key VARCHAR(40) NOT NULL, host_id VARCHAR(36) NOT NULL, repository VARCHAR(255) NOT NULL, packages CLOB NOT NULL, ulimits CLOB NOT NULL, setup_command CLOB DEFAULT NULL, start_command CLOB DEFAULT NULL, stage VARCHAR(20) NOT NULL, deploy_key VARCHAR(255) DEFAULT NULL, last_failure CLOB DEFAULT NULL, last_failure_at DATETIME DEFAULT NULL, configured_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_F026D644166D1F9C ON environments_environment (project_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE environments_environment');
	}
}
