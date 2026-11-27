<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Environments\Application\Query\EnvironmentTargetQuery;
use App\Instructions\Application\Query\InstructionSetQuery;
use App\Instructions\Application\Query\InstructionSetView;
use App\Providers\Application\Command\ReportLimitsCommand;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Port\TurnRequest;
use App\Providers\Application\Query\PreparedTurn;
use App\Providers\Application\Query\PrepareTurnQuery;
use App\Providers\Application\Query\ReadTurnQuery;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;

/**
 * Runs, Application: handles TryTurnCommand.
 *
 * The steps every turn takes: find where the project runs (Environments), gather what Lenny
 * gives its turns (Instructions: the guidance as one file, the skills as one plugin), have the
 * provider prepare the command and credential (Providers), run it in the container (TurnRunner),
 * read the outcome and keep the limits it reported.
 */
#[AsCommandHandler]
final readonly class TryTurnHandler
{
	/** Reading and searching only: the agent changes nothing. */
	public const array READ_ONLY_TOOLS = ['Read', 'Grep', 'Glob', 'Skill'];

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private TurnRunner $runner,
	) {
	}

	public function __invoke(TryTurnCommand $command): TurnOutcome
	{
		$target = $this->queries->ask(new EnvironmentTargetQuery($command->project), EnvironmentTarget::class);
		$provider = $target->provider ?? throw NoProvider::of($command->project);
		$instructions = $this->queries->ask(new InstructionSetQuery($command->project), InstructionSetView::class);

		$turnId = 'try-'.bin2hex(random_bytes(6));
		$folder = $this->runner->folder($turnId);
		$files = [];
		if ('' !== $instructions->guidance) {
			$files['instructions.md'] = $instructions->guidance."\n";
		}
		if ([] !== $instructions->skills) {
			$files['plugin/.claude-plugin/plugin.json'] = (string) json_encode(['name' => 'lenny', 'version' => '1.0.0', 'description' => 'Skills written in Lenny'], \JSON_PRETTY_PRINT);
			foreach ($instructions->skills as $skill) {
				$files['plugin/skills/'.$skill->name.'/SKILL.md'] = $skill->file();
			}
		}

		$request = new TurnRequest(
			$command->message,
			tools: self::READ_ONLY_TOOLS,
			instructionsFile: isset($files['instructions.md']) ? $folder.'/instructions.md' : null,
			pluginDirs: [] === $instructions->skills ? [] : [$folder.'/plugin'],
		);
		$prepared = $this->queries->ask(new PrepareTurnQuery($provider, $request), PreparedTurn::class);
		$output = $this->runner->run($target, $turnId, new TurnFiles($files), $prepared, 600);

		$outcome = $this->queries->ask(new ReadTurnQuery($provider, $output), TurnOutcome::class);
		if (null !== $outcome->limits) {
			$this->commands->dispatch(new ReportLimitsCommand($provider, $outcome->limits));
		}

		return $outcome;
	}
}
