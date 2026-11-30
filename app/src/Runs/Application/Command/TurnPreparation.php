<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Environments\Application\Query\EnvironmentTargetQuery;
use App\Instructions\Application\Query\InstructionSetQuery;
use App\Instructions\Application\Query\InstructionSetView;
use App\Providers\Application\Port\ToolAccess;
use App\Providers\Application\Port\TurnRequest;
use App\Providers\Application\Query\EffortLevelsQuery;
use App\Providers\Application\Query\EffortLevelsView;
use App\Providers\Application\Query\ModelsQuery;
use App\Providers\Application\Query\ModelsView;
use App\Providers\Application\Query\PreparedTurn;
use App\Providers\Application\Query\PrepareTurnQuery;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;
use App\Shared\Application\Bus\QueryBus;

/**
 * Runs, Application: what every turn starts with: where the project runs (Environments), what
 * Barney gives it (Instructions: the guidance as one file, preceded by `$preface`; the skills in the
 * Agent Skills layout, both where TurnRequest says), and the command, the program's own files and
 * the credential (Providers), with read-only tools: the agent changes nothing, until building lands.
 */
final readonly class TurnPreparation
{
	public function __construct(
		private QueryBus $queries,
		private TurnRunner $runner,
	) {
	}

	/**
	 * @throws NoProvider
	 */
	public function target(string $project): EnvironmentTarget
	{
		$target = $this->queries->ask(new EnvironmentTargetQuery($project), EnvironmentTarget::class);
		if (null === $target->provider) {
			throw NoProvider::of($project);
		}

		return $target;
	}

	/**
	 * The effort a turn runs at: the one asked for, which must be one of the provider's levels, or
	 * the recommended one; null when the provider's program has no effort setting.
	 *
	 * @throws \InvalidArgumentException when the effort asked for is not one of its levels
	 */
	public function effort(EnvironmentTarget $target, ?string $asked): ?string
	{
		$levels = $this->queries->ask(new EffortLevelsQuery((string) $target->provider), EffortLevelsView::class);
		if ([] === $levels->levels) {
			return null;
		}
		if (null === $asked || '' === $asked) {
			return $levels->recommended;
		}
		if (!\in_array($asked, $levels->levels, true)) {
			throw new \InvalidArgumentException('That effort is not one this AI provider offers.');
		}

		return $asked;
	}

	/**
	 * The model a turn runs on: the one asked for, which must be one of the provider's models, or
	 * null for its default (the turn then follows a change of the program's default).
	 *
	 * @throws \InvalidArgumentException when the model asked for is not one of its models
	 */
	public function model(EnvironmentTarget $target, ?string $asked): ?string
	{
		if (null === $asked || '' === $asked) {
			return null;
		}
		$models = $this->queries->ask(new ModelsQuery((string) $target->provider), ModelsView::class);
		if (!\array_key_exists($asked, $models->models)) {
			throw new \InvalidArgumentException('That model is not one this AI provider offers.');
		}

		return $asked;
	}

	/**
	 * A small task for the program's lightest model: no instructions, no skills, no tools, no
	 * session; only the prompt.
	 *
	 * @return array{files: TurnFiles, turn: PreparedTurn}
	 */
	public function prepareLight(EnvironmentTarget $target, string $prompt): array
	{
		$request = new TurnRequest($prompt, light: true);
		$turn = $this->queries->ask(new PrepareTurnQuery((string) $target->provider, $request), PreparedTurn::class);

		return ['files' => new TurnFiles($turn->files), 'turn' => $turn];
	}

	/**
	 * A check of the provider: its own model, no instructions, no skills, no tools, no session;
	 * only the question.
	 *
	 * @return array{files: TurnFiles, turn: PreparedTurn}
	 */
	public function prepareCheck(EnvironmentTarget $target, string $question): array
	{
		$turn = $this->queries->ask(new PrepareTurnQuery((string) $target->provider, new TurnRequest($question)), PreparedTurn::class);

		return ['files' => new TurnFiles($turn->files), 'turn' => $turn];
	}

	/**
	 * @return array{files: TurnFiles, turn: PreparedTurn}
	 */
	public function prepare(EnvironmentTarget $target, string $project, string $turnId, string $message, ?string $sessionId, string $preface = '', ?string $effort = null, ?string $model = null): array
	{
		$instructions = $this->queries->ask(new InstructionSetQuery($project), InstructionSetView::class);
		$folder = $this->runner->folder($turnId);
		$guidance = trim($preface."\n\n".$instructions->guidance);
		$files = [];
		if ('' !== $guidance) {
			$files[TurnRequest::INSTRUCTIONS_FILE] = $guidance."\n";
		}
		foreach ($instructions->skills as $skill) {
			$files[TurnRequest::SKILLS_FOLDER.'/'.$skill->name.'/SKILL.md'] = $skill->file();
		}
		$request = new TurnRequest(
			$message,
			$sessionId,
			ToolAccess::ReadOnly,
			$folder,
			'' !== $guidance,
			[] !== $instructions->skills,
			effort: $effort,
			model: $model,
		);
		$turn = $this->queries->ask(new PrepareTurnQuery((string) $target->provider, $request), PreparedTurn::class);

		// The program's own files never replace Barney's: what the agent is told stays Barney's.
		return ['files' => new TurnFiles($files + $turn->files), 'turn' => $turn];
	}
}
