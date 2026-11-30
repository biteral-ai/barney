<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Providers\Domain\Provider\ProviderKind;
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
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Protects which AI provider a project uses (docs/decisions/2026-11-30-providers-from-the-project.md),
 * with the work host replaced by a stand-in (the work runs at once in tests): a project is added
 * with one of the providers configured and none without one; its page switches it to another
 * provider, rebuilding the container while keeping the stage it reached (its clone and setup).
 */
final class ProjectProviderTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;

	private KernelBrowser $browser;

	private StandInContainers $containers;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->containers = new StandInContainers();
		self::getContainer()->set(ProjectContainers::class, $this->containers);
		self::getContainer()->get(CommandBus::class)->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		self::signIn($this->browser);
	}

	public function testAProjectIsAddedWithAProviderAndNoneWithoutOne(): void
	{
		$this->browser->request('POST', '/settings/new/projects', ['_token' => $this->token('/settings/new/projects'), 'name' => 'Litmind', 'repository' => 'git@github.com:litmind/litmind-web.git', 'host' => 'sarge']);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.alert-danger', 'Add an AI provider first');
		self::assertSame([], self::getContainer()->get(QueryBus::class)->ask(new ListProjectsQuery(), ProjectsView::class)->projects, 'Nothing is added without a provider');

		self::provider('gemini', ProviderKind::OpencodeGoogle);
		$form = $this->browser->request('GET', '/settings/new/projects')->filter('.workspaceMain form[method=post]')->last()->form(['name' => 'Litmind', 'repository' => 'git@github.com:litmind/litmind-web.git', 'host' => 'sarge']);
		$provider = $form['provider'];
		self::assertInstanceOf(ChoiceFormField::class, $provider);
		self::assertSame('gemini', $provider->getValue(), 'The only provider is chosen already');
		$this->browser->submit($form);
		self::assertResponseRedirects('/settings/projects/litmind');
		self::assertSame('gemini', $this->environment()->provider);
	}

	public function testAProjectsPageSwitchesItToAnotherProviderKeepingItsClone(): void
	{
		self::provider('claude');
		self::provider('gemini', ProviderKind::OpencodeGoogle);
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		$commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$commands->dispatch(new CloneRepositoryCommand('litmind'));

		$this->browser->request('POST', '/settings/projects/litmind', ['_token' => $this->token('/settings/projects/litmind'), 'action' => 'provider', 'provider' => 'gemini']);
		self::assertResponseRedirects('/settings/projects/litmind');

		$environment = $this->environment();
		self::assertSame('gemini', $environment->provider);
		self::assertSame('cloned', $environment->stage, 'The clone is kept: no new deploy key, no new clone');
		self::assertCount(2, $this->containers->created, 'The container was built again, with the new program');
	}

	private function token(string $page): string
	{
		return (string) $this->browser->request('GET', $page)->filter('.workspaceMain form input[name=_token]')->attr('value');
	}

	private function environment(): EnvironmentView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ShowEnvironmentQuery('litmind'), EnvironmentView::class);
	}
}
