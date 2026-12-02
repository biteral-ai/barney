<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Access\Infrastructure\Security\PersonUserProvider;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\KeepPrivateFileCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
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
 * page drawn for one project is not started in another one a second window switched to since,
 * adding a project whose environment is refused leaves no project behind, and a project's private
 * file is saved and removed only through that project's own page.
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
			'repository' => 'https://github.com/litmind/litmind-web',
			'host' => 'sarge',
			// Refused by the environment, after the project itself was added in the same transaction.
			'packages' => 'jq;touch',
		]);
		$this->browser->submit($form);

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.alert-danger');
		self::assertSame([], $this->projects(), 'The project was not added without its environment');
	}

	public function testAPrivateFileIsReachedOnlyThroughItsOwnProject(): void
	{
		$commands = self::getContainer()->get(CommandBus::class);
		$person = self::person();
		$this->browser->loginUser(self::getContainer()->get(PersonUserProvider::class)->loadUserByIdentifier($person['email']));
		self::provider();
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		foreach (['litmind', 'wheeeels'] as $key) {
			$commands->dispatch(new AddProjectCommand($key, ucfirst($key)));
			$commands->dispatch(new ConfigureEnvironmentCommand($key, 'sarge', 'git@github.com:litmind/'.$key.'.git', provider: 'claude'));
		}
		$commands->dispatch(new KeepPrivateFileCommand('litmind', 'app/.env', 'DB_PWD=litmind'));
		$token = (string) $this->browser->request('GET', '/settings/projects/wheeeels')->filter('.workspaceMain form input[name=_token]')->attr('value');

		$this->browser->request('POST', '/settings/projects/wheeeels/files/remove?path=app/.env', ['_token' => $token, 'confirm_code' => self::codeFor($person['secret'])]);
		self::assertSelectorTextContains('.alert-danger', 'no such private file', 'Another project keeps no such file, whoever asks');
		$this->browser->request('POST', '/settings/projects/wheeeels/files', ['_token' => $token, 'path' => 'app/.env', 'privateFile' => 'DB_PWD=wheeeels']);

		self::assertSame(['app/.env'], $this->kept('litmind'), 'Another project\'s page neither removed nor replaced it');
		self::assertSame(['app/.env'], $this->kept('wheeeels'), 'Saved for the project whose page it was, as a file of its own');
	}

	/**
	 * @return list<string> the paths of the private files a project keeps
	 */
	private function kept(string $project): array
	{
		$files = self::getContainer()->get(QueryBus::class)->ask(new ShowEnvironmentQuery($project), EnvironmentView::class)->files;

		return array_values(array_column(array_filter($files, static fn (array $file): bool => null !== $file['savedAt']), 'path'));
	}

	/**
	 * @return list<\App\Projects\Application\Query\ProjectView>
	 */
	private function projects(): array
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ListProjectsQuery(), ProjectsView::class)->projects;
	}
}
