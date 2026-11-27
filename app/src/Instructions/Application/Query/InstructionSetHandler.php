<?php

declare(strict_types=1);

namespace App\Instructions\Application\Query;

use App\Instructions\Application\Command\Scopes;
use App\Instructions\Domain\Instruction\Instruction;
use App\Instructions\Domain\Instruction\InstructionKind;
use App\Instructions\Domain\Instruction\InstructionRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Instructions, Application: handles InstructionSetQuery.
 *
 * The guidance text says where each part comes from, so the agent (and a person reading a turn's
 * files) can tell the owner's global guidance from the project's.
 */
#[AsQueryHandler]
final readonly class InstructionSetHandler
{
	public function __construct(
		private InstructionRepository $instructions,
		private Scopes $scopes,
	) {
	}

	public function __invoke(InstructionSetQuery $query): InstructionSetView
	{
		$globals = $this->instructions->ofScope(null);
		$own = $this->instructions->ofScope($this->scopes->project($query->project));

		$parts = [];
		foreach (['Guidance for every project' => $globals, 'Guidance for this project' => $own] as $title => $files) {
			$text = $this->guidance($files);
			if ('' !== $text) {
				$parts[] = '# '.$title."\n\n".$text;
			}
		}

		$skills = [];
		foreach ([...$globals, ...$own] as $file) {
			if (InstructionKind::Skill === $file->kind()) {
				$skills[$file->name()] = new SkillView($file->name(), (string) $file->description(), $file->body());
			}
		}
		ksort($skills);

		return new InstructionSetView(implode("\n\n", $parts), array_values($skills));
	}

	/**
	 * @param list<Instruction> $files
	 */
	private function guidance(array $files): string
	{
		$texts = [];
		foreach ([InstructionKind::Rule, InstructionKind::Guide] as $kind) {
			foreach ($files as $file) {
				if ($kind === $file->kind()) {
					$texts[] = (InstructionKind::Rule === $kind ? '## Rule: '.$file->name()."\n\n" : '').$file->body();
				}
			}
		}

		return implode("\n\n", $texts);
	}
}
