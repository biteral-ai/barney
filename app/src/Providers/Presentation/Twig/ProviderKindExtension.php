<?php

declare(strict_types=1);

namespace App\Providers\Presentation\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Providers, Presentation: what the screens show of a kind of provider besides words: the
 * `provider_logo` filter (the AI company's mark, from Simple Icons, kept in
 * `assets/icons/simple-icons/`) and the `provider_key_page` filter (the page where its API key is
 * made, linked beside the field that takes it).
 */
final readonly class ProviderKindExtension
{
	/** @var array<string, string> by ProviderKind value */
	public const array LOGOS = [
		'claude-code' => 'simple-icons:claude',
		'opencode-google' => 'simple-icons:googlegemini',
	];

	/** @var array<string, string> by ProviderKind value */
	public const array KEY_PAGES = [
		'claude-code' => 'https://platform.claude.com/settings/keys',
		'opencode-google' => 'https://aistudio.google.com/apikey',
	];

	#[AsTwigFilter('provider_logo')]
	public function logo(string $kind): string
	{
		return self::LOGOS[$kind] ?? 'tabler:box';
	}

	#[AsTwigFilter('provider_key_page')]
	public function keyPage(string $kind): ?string
	{
		return self::KEY_PAGES[$kind] ?? null;
	}
}
