<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application port: how a program runs one turn: the files it needs in the turn's
 * folder, its command line, the models it offers, how hard it may think, and its lightest model.
 */
interface TurnDriver
{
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
	 * @param string $model one of models(), or lightModel()
	 *
	 * @return list<string>
	 */
	public function turnCommand(TurnRequest $request, string $model): array;

	/**
	 * The models a person may choose for a turn, as the program names them, each with the name
	 * people know it by, in the order the box's model switch lists them. Barney passes the chosen
	 * one in TurnRequest::$model.
	 *
	 * @return array<string, string> the program's name for each model => its display name
	 */
	public function models(): array;

	/**
	 * The model a turn runs on when none is chosen (one of models()).
	 */
	public function defaultModel(): string;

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
}
