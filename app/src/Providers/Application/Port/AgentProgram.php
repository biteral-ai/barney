<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

use App\Providers\Domain\Provider\CredentialKind;

/**
 * Providers, Application port: one AI program Barney drives (Claude Code, opencode). Adding a
 * provider is adding one implementation; nothing else in Barney knows which program runs a turn.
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
	 * The version Barney was last tested with: what a new provider pins.
	 */
	public function testedVersion(): string;

	/**
	 * The lines of a Dockerfile that install this release, checked against its checksum.
	 */
	public function imageInstructions(string $version, string $checksum): string;

	/**
	 * The kinds of credential the program can be paid with, the one to propose first.
	 *
	 * @return non-empty-list<CredentialKind>
	 */
	public function credentialKinds(): array;

	/**
	 * The environment variable the program reads this kind of credential from.
	 *
	 * @throws \InvalidArgumentException for a kind not in credentialKinds()
	 */
	public function credentialVariable(CredentialKind $kind): string;

	/**
	 * The files the program needs in the turn's folder besides Barney's own (TurnRequest), by path
	 * relative to that folder: whatever makes it find the instructions and skills there.
	 *
	 * @return array<string, string>
	 */
	public function turnFiles(TurnRequest $request): array;

	/**
	 * The command that runs one turn, as a list: the program and its arguments.
	 *
	 * @param string|null $model the provider's model, or null for the program's default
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
	 * Whether the program reports usage limits with its turns (TurnOutcome::$limits). Settings only
	 * promises limits for a program that has them.
	 */
	public function reportsLimits(): bool;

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
	 *
	 * @param string|null $model the model the turn was started with (as given to turnCommand()), for
	 *                           a program whose output does not name it
	 */
	public function readTurn(string $output, ?string $model): TurnOutcome;
}
