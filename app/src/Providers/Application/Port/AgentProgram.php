<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

use App\Providers\Domain\Provider\CredentialKind;

/**
 * Providers, Application port: one AI program Barney drives (Claude Code first). Adding a provider
 * is adding one implementation; nothing else in Barney knows which program runs a turn.
 */
interface AgentProgram
{
	/**
	 * The checksum the program's publisher gives for this release, for the image to check.
	 *
	 * @throws \RuntimeException when the release cannot be found
	 */
	public function releaseChecksum(string $version): string;

	/**
	 * The lines of a Dockerfile that install this release, checked against its checksum.
	 */
	public function imageInstructions(string $version, string $checksum): string;

	/**
	 * The environment variable the program reads this kind of credential from.
	 */
	public function credentialVariable(CredentialKind $kind): string;

	/**
	 * The command that runs one turn, as a list: the program and its arguments.
	 *
	 * @return list<string>
	 */
	public function turnCommand(TurnRequest $request, ?string $model): array;

	/**
	 * How hard the program may think on a turn, as it names the levels, lowest first; empty when it
	 * has no such setting. Barney shows them as the box's effort switch and passes the chosen one in
	 * TurnRequest::$effort.
	 *
	 * @return list<string>
	 */
	public function effortLevels(): array;

	/**
	 * The level Barney recommends and chooses when none is (one of effortLevels()), or null.
	 */
	public function recommendedEffort(): ?string;

	/**
	 * The program's lightest, quickest model, for small tasks such as naming a job.
	 */
	public function lightModel(): string;

	/**
	 * One short line per thing the agent did in this part of a turn's output (whole lines only):
	 * which file it read, what it searched, what it said. For following a turn as it runs.
	 *
	 * @return list<string>
	 */
	public function describeProgress(string $lines): array;

	/**
	 * Reads what the program printed for one turn.
	 */
	public function readTurn(string $output): TurnOutcome;
}
