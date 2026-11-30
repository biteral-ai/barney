<?php

declare(strict_types=1);

namespace App\Tests\Jobs\Presentation;

use App\Jobs\Application\Command\OpenJobCommand;
use App\Jobs\Domain\Job\JobId;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects the owner's rule that the interface never shows two projects at once (2026-11-27):
 * the job list lists only the current project's jobs, and another project's job cannot be opened
 * by its address, answering 404 exactly like a job that does not exist.
 */
final class JobListShowsOneProjectTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;

	private KernelBrowser $browser;
	private JobId $litmindJob;
	private JobId $wheeeelsJob;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		self::resetLimits();
		self::signIn($this->browser);
		$commands = $container->get(CommandBus::class);

		$litmind = $commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$wheeeels = $commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::assertInstanceOf(ProjectId::class, $litmind);
		self::assertInstanceOf(ProjectId::class, $wheeeels);

		$litmindJob = $commands->dispatch(new OpenJobCommand($litmind->toString(), 'Scene feed fails for authors without a city', 'sentry'));
		$wheeeelsJob = $commands->dispatch(new OpenJobCommand($wheeeels->toString(), 'Route export drops the last point', 'backlog'));
		self::assertInstanceOf(JobId::class, $litmindJob);
		self::assertInstanceOf(JobId::class, $wheeeelsJob);
		$this->litmindJob = $litmindJob;
		$this->wheeeelsJob = $wheeeelsJob;
		$this->choose('Litmind');
	}

	public function testTheListShowsOnlyTheCurrentProjectsJobs(): void
	{
		$this->browser->request('GET', '/jobs/new');

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.jobList', 'Scene feed fails for authors without a city');
		self::assertSelectorTextNotContains('body', 'Route export drops the last point');
	}

	public function testAnotherProjectsJobCannotBeOpenedByItsAddress(): void
	{
		$this->browser->request('GET', '/jobs/'.$this->wheeeelsJob->toString());

		self::assertResponseStatusCodeSame(404);
	}

	public function testTheCurrentProjectsJobOpens(): void
	{
		$this->browser->request('GET', '/jobs/'.$this->litmindJob->toString());

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.workspaceMain h1', 'Scene feed fails for authors without a city');
	}

	public function testSwitchingProjectSwitchesEverything(): void
	{
		$this->choose('Wheeeels');
		$this->browser->followRedirect();

		self::assertSelectorTextContains('.jobList', 'Route export drops the last point');
		self::assertSelectorTextNotContains('body', 'Scene feed fails for authors without a city');

		$this->browser->request('GET', '/jobs/'.$this->litmindJob->toString());
		self::assertResponseStatusCodeSame(404);
	}

	/**
	 * Chooses a project as a person does: on the dashboard when none is chosen, from the switcher
	 * at the top of the left column otherwise.
	 */
	private function choose(string $name): void
	{
		$crawler = $this->browser->request('GET', '/dashboard');
		$choice = $crawler->filter('.projectHeaderList button[name=project]')->reduce(static fn ($button): bool => str_contains($button->text(), $name));
		if (1 === $choice->count()) {
			$this->browser->submit($choice->form());

			return;
		}
		$id = array_values(array_filter(self::getContainer()->get(QueryBus::class)->ask(new ListProjectsQuery(), ProjectsView::class)->projects, static fn (ProjectView $project): bool => $name === $project->name))[0]->id;
		$this->browser->submit($crawler->filter('form[data-dashboard-target=choose]')->form(['project' => $id]));
	}
}
