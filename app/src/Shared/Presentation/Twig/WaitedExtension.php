<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Twig;

use App\Shared\Domain\Time\Clock;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Shared kernel, Presentation: the `waited` Twig filter, how long ago a moment was, in the
 * shortest words that still read at a glance ("38 min", "2 h", "3 d"), as the job list shows it;
 * and `ago`, the same said as a moment in the past ("38 min ago", or "just now", never "just now
 * ago"), for a sentence that tells when something happened.
 */
final readonly class WaitedExtension
{
	public function __construct(
		private Clock $clock,
		private TranslatorInterface $translator,
	) {
	}

	#[AsTwigFilter('waited')]
	public function waited(\DateTimeImmutable $since): string
	{
		$minutes = max(0, intdiv($this->clock->now()->getTimestamp() - $since->getTimestamp(), 60));

		return match (true) {
			$minutes < 1 => $this->translator->trans('time.now'),
			$minutes < 60 => $this->translator->trans('time.minutes', ['count' => $minutes]),
			$minutes < 60 * 48 => $this->translator->trans('time.hours', ['count' => intdiv($minutes, 60)]),
			default => $this->translator->trans('time.days', ['count' => intdiv($minutes, 60 * 24)]),
		};
	}

	#[AsTwigFilter('ago')]
	public function ago(\DateTimeImmutable $moment): string
	{
		return $this->clock->now()->getTimestamp() - $moment->getTimestamp() < 60 ? $this->translator->trans('time.now') : $this->translator->trans('time.ago', ['when' => $this->waited($moment)]);
	}
}
