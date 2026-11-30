<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Presentation\Twig\MarkdownExtension;
use PHPUnit\Framework\TestCase;

/**
 * Protects what an agent's reply can put into Barney's pages: no HTML of its own, no script or
 * data links, and no image the browser would fetch (an address can carry what the agent read).
 */
final class MarkdownTest extends TestCase
{
	public function testAnAgentsReplyCarriesNoScriptNoUnsafeLinkAndNoImage(): void
	{
		$html = new MarkdownExtension()->markdown('![what it read](https://elsewhere.example/?d=secret) [x](javascript:alert(1)) [y](data:text/html;base64,PHNjcmlwdD4=) <script>alert(1)</script> [ok](https://example.org)');

		self::assertStringNotContainsString('<img', $html, 'An image would be fetched by the browser');
		self::assertStringContainsString('<a href="https://elsewhere.example/?d=secret" rel="noopener noreferrer">what it read</a>', $html);
		self::assertStringNotContainsString('javascript:', $html);
		self::assertStringNotContainsString('data:text', $html);
		self::assertStringNotContainsString('<script', $html);
		self::assertStringContainsString('<a href="https://example.org" rel="noopener noreferrer">ok</a>', $html);
	}
}
