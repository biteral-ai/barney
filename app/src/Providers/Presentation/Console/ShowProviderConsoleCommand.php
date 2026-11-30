<?php

declare(strict_types=1);

namespace App\Providers\Presentation\Console;

use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\ProviderView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Providers, Presentation: `barney:providers:show <key>`.
 */
#[AsCommand(name: 'barney:providers:show', description: 'Show an AI provider and its last reported limits')]
final readonly class ShowProviderConsoleCommand
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The provider\'s key (claude)')]
		string $key,
	): int {
		try {
			$view = $this->queries->ask(new FindProviderQuery($key), ProviderView::class);
		} catch (DomainException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$percent = static fn (?float $share): string => null === $share ? 'not reported' : round($share * 100).'%';
		$io->definitionList(
			['Program' => $view->kind.' '.$view->version],
			['Release checksum' => $view->releaseChecksum],
			['Default model' => $view->defaultModel],
			['Credential' => $view->credentialKind ?? 'none yet'],
			['Weekly limit used' => $percent($view->weeklyUtilization).(null === $view->weeklyResetsAt ? '' : ', starts again '.$view->weeklyResetsAt->format('Y-m-d H:i').' UTC')],
			['Five-hour limit used' => $percent($view->sessionUtilization)],
			['Reported' => $view->limitsReportedAt?->format('Y-m-d H:i').' UTC'],
			['Spent this month' => '$'.number_format($view->spentThisMonth, 2).', today $'.number_format($view->spentToday, 2).' (UTC)'],
		);

		return Command::SUCCESS;
	}
}
