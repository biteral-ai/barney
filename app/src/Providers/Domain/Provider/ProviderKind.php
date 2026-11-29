<?php

declare(strict_types=1);

namespace App\Providers\Domain\Provider;

/**
 * Providers, Domain: which program an AI provider is driven through. Each kind is one adapter
 * behind the same port (docs/decisions/2026-11-27-providers.md). A kind names the program and,
 * for a program that drives several AI companies' models, whose: the credential depends on it.
 */
enum ProviderKind: string
{
	case ClaudeCode = 'claude-code';

	/** Google's Gemini models through opencode (docs/decisions/2026-11-29-opencode-google.md). */
	case OpencodeGoogle = 'opencode-google';
}
