<?php

declare(strict_types=1);

namespace App\Tests\Items\Presentation;

use App\Items\Application\Command\OpenItemCommand;
use App\Items\Domain\Item\ItemId;
use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects the owner's rule that the interface never shows two projects at once (2026-11-27):
 * the Inbox lists only the current project's items, and another project's item cannot be opened
 * by its address, answering 404 exactly like an item that does not exist.
 */
final class InboxShowsOneProjectTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;

	private KernelBrowser $browser;
	private ItemId $litmindItem;
	private ItemId $wheeeelsItem;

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

		$litmindItem = $commands->dispatch(new OpenItemCommand($litmind->toString(), 'Scene feed fails for authors without a city', 'sentry'));
		$wheeeelsItem = $commands->dispatch(new OpenItemCommand($wheeeels->toString(), 'Route export drops the last point', 'backlog'));
		self::assertInstanceOf(ItemId::class, $litmindItem);
		self::assertInstanceOf(ItemId::class, $wheeeelsItem);
		$this->litmindItem = $litmindItem;
		$this->wheeeelsItem = $wheeeelsItem;
	}

	public function testTheInboxListsOnlyTheCurrentProjectsItems(): void
	{
		$this->browser->request('GET', '/');

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.list-group', 'Scene feed fails for authors without a city');
		self::assertSelectorTextNotContains('body', 'Route export drops the last point');
	}

	public function testAnotherProjectsItemCannotBeOpenedByItsAddress(): void
	{
		$this->browser->request('GET', '/items/'.$this->wheeeelsItem->toString());

		self::assertResponseStatusCodeSame(404);
	}

	public function testTheCurrentProjectsItemOpens(): void
	{
		$this->browser->request('GET', '/items/'.$this->litmindItem->toString());

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('h2', 'Scene feed fails for authors without a city');
	}

	public function testSwitchingProjectSwitchesEverything(): void
	{
		$crawler = $this->browser->request('GET', '/');
		$form = $crawler->filter('form[action="/projects/choose"]')->form();
		$wheeeels = $crawler->filter('select[name=project] option')->reduce(static fn ($option): bool => 'Wheeeels' === $option->text())->attr('value');
		self::assertIsString($wheeeels);
		$form['project'] = $wheeeels;
		$this->browser->submit($form);
		$this->browser->followRedirect();

		self::assertSelectorTextContains('.list-group', 'Route export drops the last point');
		self::assertSelectorTextNotContains('body', 'Scene feed fails for authors without a city');

		$this->browser->request('GET', '/items/'.$this->litmindItem->toString());
		self::assertResponseStatusCodeSame(404);
	}
}
