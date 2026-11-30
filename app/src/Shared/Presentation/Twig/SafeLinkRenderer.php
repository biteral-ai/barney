<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Twig;

use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\RegexHelper;

/**
 * Shared kernel, Presentation: renders a Markdown link, or an image, as a plain link that opens
 * without a referrer; one to a script or data address becomes its text alone.
 */
final class SafeLinkRenderer implements NodeRendererInterface
{
	public function render(Node $node, ChildNodeRendererInterface $childRenderer): \Stringable
	{
		$url = $node instanceof Link || $node instanceof Image ? $node->getUrl() : '';
		$children = $childRenderer->renderNodes($node->children());
		if ('' === $url || RegexHelper::isLinkPotentiallyUnsafe($url)) {
			return new HtmlElement('span', [], $children);
		}

		return new HtmlElement('a', ['href' => $url, 'rel' => 'noopener noreferrer'], '' === trim($children) ? htmlspecialchars($url, \ENT_QUOTES) : $children);
	}
}
