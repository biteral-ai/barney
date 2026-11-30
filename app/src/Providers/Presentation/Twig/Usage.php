<?php

declare(strict_types=1);

namespace App\Providers\Presentation\Twig;

use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Time\Clock;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Providers, Presentation: each provider's use in the navigation, as fits how it is paid for.
 *
 * - A subscription (limits over time windows): its weekly limit as a bar, with a mark where the
 *   use would be at an even pace, the share of the week already gone. Use to the right of the mark
 *   means the week will run out before it ends. Shown once the limits have been reported.
 * - Paid per token (an API key): what its turns cost this month and today (UTC), as their programs
 *   reckoned it.
 * - Before both, every provider whose credential a turn found refused (an expired or revoked token,
 *   a deleted key), linking to its page, where a new one is pasted.
 */
#[AsTwigComponent('Providers:Usage', template: 'components/Providers/Usage.html.twig')]
final class Usage
{
	private const int WEEK = 7 * 24 * 3600;

	public function __construct(
		private readonly QueryBus $queries,
		private readonly Clock $clock,
	) {
	}

	/**
	 * The providers whose credential was refused, until a new one is given or a turn is let in.
	 *
	 * @return list<array{key: string, name: string, kind: 'token'|'key'}>
	 */
	public function refused(): array
	{
		$refused = [];
		foreach ($this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers as $provider) {
			if (null !== $provider->credentialRefusedAt && null !== $provider->credentialKind) {
				$refused[] = ['key' => $provider->key, 'name' => $provider->name, 'kind' => 'subscription-token' === $provider->credentialKind ? 'token' : 'key'];
			}
		}

		return $refused;
	}

	/**
	 * @return list<array{key: string, used: int, pace: int, resetsAt: \DateTimeImmutable, ahead: bool}|array{key: string, month: float, today: float}>
	 */
	public function uses(): array
	{
		$now = $this->clock->now()->getTimestamp();
		$uses = [];
		foreach ($this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers as $provider) {
			if (null === $provider->credentialKind) {
				continue;
			}
			if (!$provider->reportsLimits) {
				$uses[] = ['key' => $provider->key, 'month' => $provider->spentThisMonth, 'today' => $provider->spentToday];
				continue;
			}
			if (null === $provider->weeklyUtilization || null === $provider->weeklyResetsAt) {
				continue;
			}
			$gone = self::WEEK - ($provider->weeklyResetsAt->getTimestamp() - $now);
			$pace = (int) round(max(0, min(1, $gone / self::WEEK)) * 100);
			$used = (int) round(max(0, min(1, $provider->weeklyUtilization)) * 100);
			$uses[] = ['key' => $provider->key, 'used' => $used, 'pace' => $pace, 'resetsAt' => $provider->weeklyResetsAt, 'ahead' => $used > $pace];
		}

		return $uses;
	}
}
