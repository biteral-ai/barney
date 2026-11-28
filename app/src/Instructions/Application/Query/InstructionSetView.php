<?php

declare(strict_types=1);

namespace App\Instructions\Application\Query;

/**
 * Instructions, Application read model: everything Barney gives one project's turns: the guides
 * and rules as one text (globals first, then the project's), and the skills (a project's skill
 * replaces a global one of the same name).
 */
final readonly class InstructionSetView
{
	/**
	 * @param list<SkillView> $skills
	 */
	public function __construct(
		public string $guidance,
		public array $skills,
	) {
	}

	public function isEmpty(): bool
	{
		return '' === $this->guidance && [] === $this->skills;
	}
}
