<?php

declare(strict_types=1);

namespace App\Backups\Application\Port;

/**
 * Backups, Application port: the installation's database, as a backup sees it.
 */
interface Database
{
	/**
	 * A consistent copy of the whole database, made without stopping anything, as the bytes of a
	 * database file.
	 */
	public function snapshot(): string;

	/**
	 * The newest schema change applied (the latest migration), recorded in each backup.
	 */
	public function schemaVersion(): string;

	/**
	 * Writes a backup's database next to the live one and checks it is whole and is Barney's. Work
	 * queued in it is dropped and work under way in it is closed (turns failed, environments no
	 * longer busy): it belongs to a moment that has passed and nothing will carry it on. Returns
	 * where it is.
	 *
	 * @throws \RuntimeException when it is not a whole Barney database
	 */
	public function prepare(string $bytes): string;

	/**
	 * Brings a prepared database's schema up to date, before it is put in place: a migration that
	 * fails leaves the live database as it was.
	 *
	 * @throws \RuntimeException
	 */
	public function migrate(string $prepared): void;

	/**
	 * Puts a prepared (and migrated) database in place of the live one. Every connection to the old
	 * one must be closed first; this closes this process's own.
	 *
	 * @throws \RuntimeException
	 */
	public function replace(string $prepared): void;

	/**
	 * Removes a prepared database that will not be used.
	 */
	public function discard(string $prepared): void;
}
