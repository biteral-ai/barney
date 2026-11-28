<?php

declare(strict_types=1);

namespace App\Runs\Presentation\Twig;

use App\Runs\Application\Query\JobTurnsQuery;
use App\Runs\Application\Query\JobTurnsView;
use App\Shared\Application\Bus\QueryBus;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Runs, Presentation: what a job has cost so far, from the ledger: its turns and their tokens.
 */
#[AsTwigComponent('Runs:JobCost', template: 'components/Runs/JobCost.html.twig')]
final class JobCost
{
	public string $projectId = '';

	public string $jobId = '';

	public function __construct(private readonly QueryBus $queries)
	{
	}

	public function turns(): JobTurnsView
	{
		return $this->queries->ask(new JobTurnsQuery($this->projectId, $this->jobId), JobTurnsView::class);
	}
}
