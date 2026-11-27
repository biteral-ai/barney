<?php

declare(strict_types=1);

namespace App\Providers\Domain\Provider;

/**
 * Providers, Domain: which program an AI provider is driven through. Each kind is one adapter
 * behind the same port (docs/decisions/2026-11-27-providers.md); Claude Code is the first.
 */
enum ProviderKind: string
{
	case ClaudeCode = 'claude-code';
}
