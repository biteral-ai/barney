<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Storage and backups: the installation's bucket connection (storage_connection, one row at most),
 * the backup plan (backups_plan, one row at most), a project's logo and a person's profile image
 * (names of files in the bucket).
 */
final class Version20261128105108 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Storage connection, backup plan, project logos and profile images';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE backups_plan (enabled BOOLEAN NOT NULL, frequency VARCHAR(10) NOT NULL, keep INTEGER DEFAULT NULL, protected_key CLOB DEFAULT NULL, last_started_at DATETIME DEFAULT NULL, last_succeeded BOOLEAN DEFAULT NULL, last_report CLOB DEFAULT NULL, last_backup VARCHAR(20) DEFAULT NULL, id VARCHAR(20) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE TABLE storage_connection (endpoint VARCHAR(300) DEFAULT NULL, region VARCHAR(40) NOT NULL, bucket VARCHAR(63) NOT NULL, access_key_id VARCHAR(200) NOT NULL, encrypted_secret CLOB NOT NULL, path_style BOOLEAN NOT NULL, prefix VARCHAR(200) NOT NULL, checked_at DATETIME NOT NULL, id VARCHAR(20) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('ALTER TABLE access_person ADD COLUMN image VARCHAR(120) DEFAULT NULL');
		$this->addSql('ALTER TABLE projects_project ADD COLUMN logo VARCHAR(120) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE backups_plan');
		$this->addSql('DROP TABLE storage_connection');
		$this->addSql('CREATE TEMPORARY TABLE __temp__access_person AS SELECT email, name, password_hash, authenticator_secret, recovery_code_fingerprints, invitation_fingerprint, invitation_expires_at, setup_completed_at, credentials_version, created_at, id FROM access_person');
		$this->addSql('DROP TABLE access_person');
		$this->addSql('CREATE TABLE access_person (email VARCHAR(180) NOT NULL, name VARCHAR(200) NOT NULL, password_hash VARCHAR(255) DEFAULT NULL, authenticator_secret VARCHAR(255) DEFAULT NULL, recovery_code_fingerprints CLOB NOT NULL, invitation_fingerprint VARCHAR(64) DEFAULT NULL, invitation_expires_at DATETIME DEFAULT NULL, setup_completed_at DATETIME DEFAULT NULL, credentials_version INTEGER NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO access_person (email, name, password_hash, authenticator_secret, recovery_code_fingerprints, invitation_fingerprint, invitation_expires_at, setup_completed_at, credentials_version, created_at, id) SELECT email, name, password_hash, authenticator_secret, recovery_code_fingerprints, invitation_fingerprint, invitation_expires_at, setup_completed_at, credentials_version, created_at, id FROM __temp__access_person');
		$this->addSql('DROP TABLE __temp__access_person');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_C6574444E7927C74 ON access_person (email)');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_C6574444F4FC794A ON access_person (invitation_fingerprint)');
		$this->addSql('CREATE TEMPORARY TABLE __temp__projects_project AS SELECT project_key, name, created_at, id FROM projects_project');
		$this->addSql('DROP TABLE projects_project');
		$this->addSql('CREATE TABLE projects_project (project_key VARCHAR(40) NOT NULL, name VARCHAR(200) NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('INSERT INTO projects_project (project_key, name, created_at, id) SELECT project_key, name, created_at, id FROM __temp__projects_project');
		$this->addSql('DROP TABLE __temp__projects_project');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_270CBFF18EB714A ON projects_project (project_key)');
	}
}
