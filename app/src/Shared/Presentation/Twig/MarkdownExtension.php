<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Twig;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\MarkdownConverter;
use Twig\Attribute\AsTwigFilter;

/**
 * Shared kernel, Presentation: `|markdown`, for text an agent wrote. Any HTML in it is escaped,
 * never passed through; links can only be web or mail links, and open without telling the other
 * site where they came from; an image is shown as a link to it, never fetched: an agent (or a page
 * it read) can put neither script nor a hidden form into Barney's pages, nor make the browser send
 * what it read to another site by loading an image.
 */
final class MarkdownExtension
{
	private ?MarkdownConverter $converter = null;

	#[AsTwigFilter('markdown', isSafe: ['html'])]
	public function markdown(string $text): string
	{
		return (string) $this->converter()->convert($text);
	}

	private function converter(): MarkdownConverter
	{
		if (null === $this->converter) {
			$environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 50]);
			$environment->addExtension(new CommonMarkCoreExtension());
			$environment->addRenderer(Link::class, new SafeLinkRenderer(), 10);
			$environment->addRenderer(Image::class, new SafeLinkRenderer(), 10);
			$this->converter = new MarkdownConverter($environment);
		}

		return $this->converter;
	}
}
