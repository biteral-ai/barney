<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Runs: the effort a turn runs at (one of its AI program's levels, chosen in the box), or none for
 * the turns before it existed and for programs without such a setting.
 */
final class Version20261129090000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'The effort a turn runs at';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE runs_turn ADD COLUMN effort VARCHAR(10) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE runs_turn DROP COLUMN effort');
	}
}
