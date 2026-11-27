<?php

declare(strict_types=1);

namespace App\Instructions\Application\Query;

/**
 * Instructions, Application read model: one skill as a turn gets it.
 */
final readonly class SkillView
{
	public function __construct(
		public string $name,
		public string $description,
		public string $body,
	) {
	}

	/**
	 * The skill's file as the agent's program reads it: a front matter with its name and
	 * description, then its text.
	 */
	public function file(): string
	{
		return "---\nname: ".$this->name."\ndescription: ".json_encode($this->description, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)."\n---\n\n".$this->body."\n";
	}
}
