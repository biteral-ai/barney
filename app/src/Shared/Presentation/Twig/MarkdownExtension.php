<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Twig;

use League\CommonMark\CommonMarkConverter;
use Twig\Attribute\AsTwigFilter;

/**
 * Shared kernel, Presentation: `|markdown`, for text an agent wrote. Any HTML in it is escaped,
 * never passed through, and links can only be web or mail links, so an agent (or a page it read)
 * cannot put script or a hidden form into Barney's pages.
 */
final class MarkdownExtension
{
	private ?CommonMarkConverter $converter = null;

	#[AsTwigFilter('markdown', isSafe: ['html'])]
	public function markdown(string $text): string
	{
		$this->converter ??= new CommonMarkConverter(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 50]);

		return (string) $this->converter->convert($text);
	}
}
