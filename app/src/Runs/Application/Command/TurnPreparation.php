<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Environments\Application\Query\EnvironmentTargetQuery;
use App\Instructions\Application\Query\InstructionSetQuery;
use App\Instructions\Application\Query\InstructionSetView;
use App\Providers\Application\Port\TurnRequest;
use App\Providers\Application\Query\PreparedTurn;
use App\Providers\Application\Query\PrepareTurnQuery;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;
use App\Shared\Application\Bus\QueryBus;

/**
 * Runs, Application: what every turn starts with: where the project runs (Environments), what
 * Barney gives it (Instructions: the guidance as one file, preceded by `$preface`; the skills as one
 * plugin), and the command and credential (Providers), with the tools the turn allows.
 */
final readonly class TurnPreparation
{
	/** Reading and searching only: the agent changes nothing. Every turn, until building lands. */
	public const array READ_ONLY_TOOLS = ['Read', 'Grep', 'Glob', 'Skill'];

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
	 * A small task for the program's lightest model: no instructions, no skills, no tools, no
	 * session; only the prompt.
	 *
	 * @return array{files: TurnFiles, turn: PreparedTurn}
	 */
	public function prepareLight(EnvironmentTarget $target, string $prompt): array
	{
		$request = new TurnRequest($prompt, null, [], null, [], true);

		return ['files' => new TurnFiles([]), 'turn' => $this->queries->ask(new PrepareTurnQuery((string) $target->provider, $request), PreparedTurn::class)];
	}

	/**
	 * @return array{files: TurnFiles, turn: PreparedTurn}
	 */
	public function prepare(EnvironmentTarget $target, string $project, string $turnId, string $message, ?string $sessionId, string $preface = ''): array
	{
		$instructions = $this->queries->ask(new InstructionSetQuery($project), InstructionSetView::class);
		$folder = $this->runner->folder($turnId);
		$guidance = trim($preface."\n\n".$instructions->guidance);
		$files = [];
		if ('' !== $guidance) {
			$files['instructions.md'] = $guidance."\n";
		}
		if ([] !== $instructions->skills) {
			$files['plugin/.claude-plugin/plugin.json'] = (string) json_encode(['name' => 'barney', 'version' => '1.0.0', 'description' => 'Skills written in Barney'], \JSON_PRETTY_PRINT);
			foreach ($instructions->skills as $skill) {
				$files['plugin/skills/'.$skill->name.'/SKILL.md'] = $skill->file();
			}
		}
		$request = new TurnRequest(
			$message,
			$sessionId,
			self::READ_ONLY_TOOLS,
			isset($files['instructions.md']) ? $folder.'/instructions.md' : null,
			[] === $instructions->skills ? [] : [$folder.'/plugin'],
		);

		return ['files' => new TurnFiles($files), 'turn' => $this->queries->ask(new PrepareTurnQuery((string) $target->provider, $request), PreparedTurn::class)];
	}
}
