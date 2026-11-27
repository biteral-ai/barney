<?php

declare(strict_types=1);

namespace App\Providers\Presentation\Twig;

use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Time\Clock;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Providers, Presentation: each provider's weekly limit as a bar in the navigation, with a mark
 * where the use would be at an even pace: the share of the week already gone. Use to the right of
 * the mark means the week will run out before it ends.
 */
#[AsTwigComponent('Providers:WeeklyLimit', template: 'components/Providers/WeeklyLimit.html.twig')]
final class WeeklyLimit
{
	private const int WEEK = 7 * 24 * 3600;

	public function __construct(
		private readonly QueryBus $queries,
		private readonly Clock $clock,
	) {
	}

	/**
	 * @return list<array{key: string, used: int, pace: int, resetsAt: \DateTimeImmutable, ahead: bool}>
	 */
	public function limits(): array
	{
		$now = $this->clock->now()->getTimestamp();
		$limits = [];
		foreach ($this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers as $provider) {
			if (null === $provider->weeklyUtilization || null === $provider->weeklyResetsAt) {
				continue;
			}
			$gone = self::WEEK - ($provider->weeklyResetsAt->getTimestamp() - $now);
			$pace = (int) round(max(0, min(1, $gone / self::WEEK)) * 100);
			$used = (int) round(max(0, min(1, $provider->weeklyUtilization)) * 100);
			$limits[] = ['key' => $provider->key, 'used' => $used, 'pace' => $pace, 'resetsAt' => $provider->weeklyResetsAt, 'ahead' => $used > $pace];
		}

		return $limits;
	}
}
