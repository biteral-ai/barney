<?php

declare(strict_types=1);

namespace App\Tests\Providers\Application;

use App\Providers\Application\Port\TurnRequest;
use App\Providers\Application\Query\ModelsQuery;
use App\Providers\Application\Query\ModelsView;
use App\Providers\Application\Query\PreparedTurn;
use App\Providers\Application\Query\PrepareTurnQuery;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderModel;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\Providers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects which model and effort a turn runs on (ModelChoice): the box offers the current models
 * first and the rest behind "More", a turn runs on any model the account offers and on nothing
 * else (an id that is not offered becomes the default, so it never reaches the command line), and
 * an effort level the model refuses is never passed on. Before any listing, the program's own list.
 */
final class ModelChoiceTest extends KernelTestCase
{
	use FreshDatabase;
	use Providers;

	private Provider $provider;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$this->provider = self::provider();
	}

	public function testBeforeAnyListingTheProgramsOwnModelsAreOffered(): void
	{
		$choice = $this->models();

		self::assertSame('claude-sonnet-5-5', $choice->default);
		self::assertArrayHasKey('claude-opus-5-5', $choice->models);
		self::assertSame([], $choice->more);
	}

	public function testTheListedModelsAreOfferedCurrentFirstAndTheRestBehindMore(): void
	{
		$this->list();
		$choice = $this->models();

		self::assertSame(['claude-opus-5-5' => 'Opus 5.5', 'claude-sonnet-5-5' => 'Sonnet 5.5'], $choice->models);
		self::assertSame(['claude-opus-4-6' => 'Opus 4.6', 'claude-haiku-4-5' => 'Haiku 4.5'], $choice->more);
		self::assertSame('claude-sonnet-5-5', $choice->default, 'The program\'s default, when listed');
		self::assertSame(['low', 'medium', 'high', 'max'], $choice->efforts['claude-opus-4-6']);
	}

	public function testATurnRunsOnAnyOfferedModelAndOnNothingElse(): void
	{
		$this->list();

		self::assertSame('claude-opus-4-6', $this->flag($this->prepare(new TurnRequest('Why?', model: 'claude-opus-4-6')), '--model'), 'A model behind "More" runs');
		self::assertSame('claude-sonnet-5-5', $this->flag($this->prepare(new TurnRequest('Why?', model: 'claude-fable-9-9')), '--model'), 'An id not offered becomes the default');
	}

	public function testAnEffortTheModelRefusesIsNeverPassedOn(): void
	{
		$this->list();

		self::assertNull($this->flag($this->prepare(new TurnRequest('Why?', effort: 'xhigh', model: 'claude-opus-4-6')), '--effort'), 'Opus 4.6 has no xhigh');
		self::assertNull($this->flag($this->prepare(new TurnRequest('Why?', effort: 'low', model: 'claude-haiku-4-5')), '--effort'), 'Haiku 4.5 has no effort');
		self::assertSame('max', $this->flag($this->prepare(new TurnRequest('Why?', effort: 'max', model: 'claude-opus-4-6')), '--effort'));
		self::assertSame('xhigh', $this->flag($this->prepare(new TurnRequest('Why?', effort: 'xhigh', model: 'claude-opus-5-5')), '--effort'));
	}

	private function list(): void
	{
		$all = ['low', 'medium', 'high', 'xhigh', 'max'];
		$this->provider->modelsListed([
			new ProviderModel('claude-opus-5-5', 'Opus 5.5', true, 1000000, true, $all),
			new ProviderModel('claude-opus-4-6', 'Opus 4.6', false, 1000000, true, ['low', 'medium', 'high', 'max']),
			new ProviderModel('claude-sonnet-5-5', 'Sonnet 5.5', true, 1000000, true, $all),
			new ProviderModel('claude-haiku-4-5', 'Haiku 4.5', false, 200000, true, []),
		], new \DateTimeImmutable());
		self::getContainer()->get(ProviderRepository::class)->save($this->provider);
	}

	private function models(): ModelsView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ModelsQuery('claude'), ModelsView::class);
	}

	/**
	 * @return list<string>
	 */
	private function prepare(TurnRequest $request): array
	{
		return self::getContainer()->get(QueryBus::class)->ask(new PrepareTurnQuery('claude', $request), PreparedTurn::class)->command;
	}

	/**
	 * @param list<string> $command
	 */
	private function flag(array $command, string $flag): ?string
	{
		$at = array_search($flag, $command, true);

		return false === $at ? null : $command[$at + 1];
	}
}
