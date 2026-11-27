<?php

declare(strict_types=1);

namespace App\Providers\Infrastructure\ClaudeCode;

use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderKind;

/**
 * Providers, Infrastructure: the program behind each kind of provider. A new kind is one more
 * case of ProviderKind and one more line here.
 */
final readonly class KnownAgentPrograms implements AgentPrograms
{
	public function __construct(private ClaudeCodeProgram $claudeCode)
	{
	}

	public function for(ProviderKind $kind): AgentProgram
	{
		return match ($kind) {
			ProviderKind::ClaudeCode => $this->claudeCode,
		};
	}
}
