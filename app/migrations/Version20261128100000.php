<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The app is renamed Barney (docs/decisions/2026-11-28-barney.md): the values that named it in the
 * data follow. A job waiting for the app (`jobs_job.turn`) and a message written by it
 * (`conversations_message.author`) said `lenny`; they now say `barney`, the new value of
 * Jobs' Turn::Barney and Conversations' Author::Barney.
 */
final class Version20261128100000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Lenny is renamed Barney in the data: turns and message authors';
	}

	public function up(Schema $schema): void
	{
		$this->addSql("UPDATE jobs_job SET turn = 'barney' WHERE turn = 'lenny'");
		$this->addSql("UPDATE conversations_message SET author = 'barney' WHERE author = 'lenny'");
	}

	public function down(Schema $schema): void
	{
		$this->addSql("UPDATE jobs_job SET turn = 'lenny' WHERE turn = 'barney'");
		$this->addSql("UPDATE conversations_message SET author = 'lenny' WHERE author = 'barney'");
	}
}
