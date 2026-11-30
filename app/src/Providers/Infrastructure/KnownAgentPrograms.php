<?php

declare(strict_types=1);

namespace App\Providers\Infrastructure;

use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Providers\Infrastructure\Opencode\OpencodeGoogleProgram;

/**
 * Providers, Infrastructure: the program behind each kind of provider. A new kind is one more
 * case of ProviderKind and one more line here.
 */
final readonly class KnownAgentPrograms implements AgentPrograms
{
	public function __construct(
		private ClaudeCodeProgram $claudeCode,
		private OpencodeGoogleProgram $opencodeGoogle,
	) {
	}

	public function for(ProviderKind $kind): AgentProgram
	{
		return match ($kind) {
			ProviderKind::ClaudeCode => $this->claudeCode,
			ProviderKind::OpencodeGoogle => $this->opencodeGoogle,
		};
	}
}
