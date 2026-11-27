<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Instructions: the guides, rules and skills written in Lenny, global or per project.
 */
final class Version20261127154912 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Instruction files';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE instructions_instruction (project_id CHAR(36) DEFAULT NULL, kind VARCHAR(10) NOT NULL, name VARCHAR(64) NOT NULL, description CLOB DEFAULT NULL, body CLOB NOT NULL, updated_at DATETIME NOT NULL, id CHAR(36) NOT NULL, PRIMARY KEY (id))');
		$this->addSql('CREATE UNIQUE INDEX instructions_instruction_name ON instructions_instruction (project_id, kind, name)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE instructions_instruction');
	}
}
