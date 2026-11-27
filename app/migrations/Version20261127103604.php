<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The first two contexts' tables: projects (Projects) and items (Items).
 */
final class Version20261127103604 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Projects and items';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE items_item (project_id CHAR(36) NOT NULL, title VARCHAR(200) NOT NULL, source VARCHAR(20) NOT NULL, phase VARCHAR(20) NOT NULL, turn VARCHAR(10) NOT NULL, opened_at DATETIME NOT NULL, waiting_since DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE INDEX items_item_inbox ON items_item (project_id, phase, waiting_since)');
		$this->addSql('CREATE TABLE projects_project (project_key VARCHAR(40) NOT NULL, name VARCHAR(200) NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_270CBFF18EB714A ON projects_project (project_key)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE items_item');
		$this->addSql('DROP TABLE projects_project');
	}
}
