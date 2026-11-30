<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application: what one turn asks of an AI program, independent of which program.
 *
 * What Barney gives a turn lives in the turn's folder inside the container, laid out the same for
 * every program: the guidance as one Markdown file (INSTRUCTIONS_FILE) and the skills in the Agent
 * Skills layout (`SKILLS_FOLDER/<name>/SKILL.md`). Whatever else a program needs to find them
 * (AgentProgram::turnFiles()) is the adapter's to add.
 */
final readonly class TurnRequest
{
	public const string INSTRUCTIONS_FILE = 'instructions.md';
	public const string SKILLS_FOLDER = 'skills';

	/**
	 * @param string|null $folder       the turn's folder inside the container, when it has one
	 * @param bool        $instructions the folder holds INSTRUCTIONS_FILE
	 * @param bool        $skills       the folder holds SKILLS_FOLDER with at least one skill
	 * @param bool        $light        a small, quick task (naming a job): the program's lightest model
	 * @param string|null $effort       one of the program's effort levels, or null for its own default
	 * @param string|null $model        one of the program's models, or null for its default model
	 *
	 * @throws \InvalidArgumentException when instructions or skills are given without a folder
	 */
	public function __construct(
		public string $message,
		public ?string $sessionId = null,
		public ToolAccess $tools = ToolAccess::None,
		public ?string $folder = null,
		public bool $instructions = false,
		public bool $skills = false,
		public bool $light = false,
		public ?string $effort = null,
		public ?string $model = null,
	) {
		if (($instructions || $skills) && null === $folder) {
			throw new \InvalidArgumentException('Instructions and skills come in the turn\'s folder.');
		}
	}

	/**
	 * The same request with another effort (null: the program's own default).
	 */
	public function withEffort(?string $effort): self
	{
		return new self($this->message, $this->sessionId, $this->tools, $this->folder, $this->instructions, $this->skills, $this->light, $effort, $this->model);
	}

	/**
	 * The guidance file inside the container, or null when the turn has none.
	 */
	public function instructionsFile(): ?string
	{
		return $this->instructions ? $this->folder.'/'.self::INSTRUCTIONS_FILE : null;
	}

	/**
	 * The folder holding one `<name>/SKILL.md` per skill, or null when the turn has none.
	 */
	public function skillsFolder(): ?string
	{
		return $this->skills ? $this->folder.'/'.self::SKILLS_FOLDER : null;
	}
}
