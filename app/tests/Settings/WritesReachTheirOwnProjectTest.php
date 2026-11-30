<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Jobs\Application\Query\JobListQuery;
use App\Jobs\Application\Query\JobListView;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use App\Tests\Support\StandInContainers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects that what a person writes reaches the project they wrote it for: a new job written on a
 * page drawn for one project is not started in another one a second window switched to since, and
 * adding a project whose environment is refused leaves no project behind.
 */
final class WritesReachTheirOwnProjectTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;

	private KernelBrowser $browser;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		self::getContainer()->set(ProjectContainers::class, new StandInContainers());
	}

	public function testANewJobForAnotherProjectIsNotStartedInTheCurrentOne(): void
	{
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::signIn($this->browser);
		$projects = $this->projects();
		$this->browser->submit($this->browser->request('GET', '/dashboard')->filter('.projectChoiceItem[value="'.$projects[0]->id.'"]')->form());
		$page = $this->browser->request('GET', '/jobs/new');
		$token = $page->filter('#composer input[name=_token]')->attr('value');
		self::assertSame($projects[0]->key, $page->filter('#composer input[name=project]')->attr('value'), 'The form says which project it was drawn for');
		$other = $projects[1]->key;

		$this->browser->request('POST', '/jobs', ['_token' => $token, 'project' => $other, 'body' => 'Meant for the other project.']);

		self::assertResponseRedirects('/jobs/new');
		foreach ($this->projects() as $project) {
			$jobs = self::getContainer()->get(QueryBus::class)->ask(new JobListQuery($project->id), JobListView::class);
			self::assertSame([[], [], []], [$jobs->folders, $jobs->loose, $jobs->archived], 'No job was started in '.$project->key);
		}
	}

	public function testAProjectWhoseEnvironmentIsRefusedIsNotAdded(): void
	{
		self::signIn($this->browser);
		self::getContainer()->get(CommandBus::class)->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		self::provider();
		$form = $this->browser->request('GET', '/settings/new/projects')->filter('.workspaceMain form[method=post]')->last()->form([
			'name' => 'Litmind',
			'repository' => 'https://example.org/not-a-github-address',
			'host' => 'sarge',
		]);
		$this->browser->submit($form);

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.alert-danger');
		self::assertSame([], $this->projects(), 'The project was not added without its environment');
	}

	/**
	 * @return list<\App\Projects\Application\Query\ProjectView>
	 */
	private function projects(): array
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ListProjectsQuery(), ProjectsView::class)->projects;
	}
}
